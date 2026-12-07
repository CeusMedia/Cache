<?php /** @noinspection PhpComposerExtensionStubsInspection */
/** @noinspection PhpMultipleClassDeclarationsInspection */
declare(strict_types=1);

/**
 *	Cache storage adapter for Redis.
 *	Supports context.
 *	@category		Library
 *	@package		CeusMedia_Cache_Adapter
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\Adapter;

use CeusMedia\Cache\Encoder\Igbinary as IgbinaryEncoder;
use CeusMedia\Cache\Encoder\JSON as JsonEncoder;
use CeusMedia\Cache\Encoder\Msgpack as MsgpackEncoder;
use CeusMedia\Cache\Encoder\Serial as SerialEncoder;
use CeusMedia\Cache\SimpleCache\Exception as SimpleCacheException;
use CeusMedia\Cache\SimpleCacheInterface;
use CeusMedia\Cache\SimpleCache\InvalidArgumentException as SimpleCacheInvalidArgumentException;
use CeusMedia\Common\ADT\URL;
use DateInterval;
use InvalidArgumentException;
use Redis as RedisClient;
use RedisException;

/**
 *	Cache storage adapter for Redis.
 *	Supports context.
 *	@category		Library
 *	@package		CeusMedia_Cache_Adapter
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@todo			support databases, see ::set
 */
class Redis extends AbstractAdapter implements SimpleCacheInterface
{
	/**	@var	array					$enabledEncoders	List of allowed encoder classes */
	protected array $enabledEncoders	= [
		IgbinaryEncoder::class,
		JsonEncoder::class,
		MsgpackEncoder::class,
		SerialEncoder::class,
	];

	/**	@var	string|NULL				$encoder */
	protected ?string $encoder			= SerialEncoder::class;

	/**	@var	RedisClient				$resource */
	protected RedisClient $resource;

	/**	@var	string					$host */
	protected string $host				= 'localhost';

	/**	@var	int						$port */
	protected int $port					= 6379;

	/**
	 *	Constructor.
	 *	@access		public
	 *	@param		string			$resource		Redis server hostname and port, eg. 'localhost:6379' (default)
	 *	@param		string|NULL		$context		Internal prefix for keys for separation
	 *	@param		integer|NULL	$expiration		Data life time in seconds or expiration timestamp
	 *	@return		void
	 *	@throws		SupportException				if Redis is not supported, PHP module not installed
	 */
	public function __construct( $resource = NULL, ?string $context = NULL, ?int $expiration = NULL )
	{
		if( !class_exists( RedisClient::class ) )
			throw new SupportException( 'No Redis support found' );

		$this->resource = new RedisClient();
		$resource = $resource ?? 'localhost:6379';
		if( 1 === preg_match('#^/#', $resource ) ){								//  absolute socket file
			$this->host	= $resource;
			$this->port	= 0;
			$this->resource->connect( $this->host );
		}
		else {
			if( 0 === preg_match( '#^[a-z0-9]+://#i', $resource ) )
				$resource	= 'schema://'.$resource;

			$url	= new URL( $resource.'/' );
			if( '' !== $url->getHost() ){
				$scheme	= $url->getScheme() !== 'schema' ? $url->getScheme().'://' : '';
				$this->host = $scheme.$url->getHost();
			}

			if( 0 !== (int) $url->getPort() )
				$this->port = (int) $url->getPort();

			$this->resource->connect( $this->host, $this->port );
			if( '' !== $url->getPassword() ){
				$credentials	= ['pass' => $url->getPassword()];
				if( '' !== $url->getUsername() )
					$credentials['user'] = $url->getUsername();
				$this->resource->auth( $credentials );
			}
		}


		if( $context !== NULL )
			$this->setContext( $context );
		if( $expiration !== NULL )
			$this->setExpiration( $expiration );
	}

	/**
	 *	Wipes clean the cache's keys of current context, or of all contexts, if no context is set.
	 *	Without context, the whole selected Redis database is flushed, since keys of this cache cannot
	 *	be told apart from other keys. Use a Redis database of its own for the cache (context suffix "@<number>").
	 *	With context, only keys of this context are removed (not of nested contexts).
	 *
	 *	@access		public
	 *	@return		bool		True on success and false on failure.
	 *	@throws		SimpleCacheException		if deleting data failed
	 */
	public function clear(): bool
	{
		try{
			if( '' === $this->getKeyPrefix() )
				return (bool) $this->resource->flushDB();
			$prefix	= $this->getKeyPrefix();
			$keys	= array_map( static fn( string $key ): string => $prefix.$key, $this->index() );
			foreach( array_chunk( $keys, 1000 ) as $chunk )
				$this->resource->unlink( $chunk );
		}
		catch( RedisException $e ){
			throw new SimpleCacheException( 'Failed to delete data: '.$e->getMessage(), 0, $e );
		}
		return TRUE;
	}

	/**
	 *	Delete an item from the cache by its unique key.
	 *
	 *	@access		public
	 *	@param		string		$key		The unique cache key of the item to delete.
	 *	@return		boolean		True if the item was successfully removed (or was not existing). False if there was an error.
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value
	 *	@throws		SimpleCacheException				if deleting data failed
	 */
	public function delete( string $key ): bool
	{
		$this->checkKey( $key );
		try{
			$this->resource->unlink( $this->getKeyPrefix().$key );
			return TRUE;
		}
		catch( RedisException $e ){
			throw new SimpleCacheException( 'Failed to delete data: '.$e->getMessage(), 0, $e );
		}
	}

	/**
	 *	Deprecated alias of clear.
	 *	@access		public
	 *	@return		static
	 *	@deprecated	use clear instead
	 *	@codeCoverageIgnore
	 *	@throws		SimpleCacheException		if deleting data failed
	 */
	public function flush(): static
	{
		$this->clear();
		return $this;
	}

	/**
	 *	Fetches a value from the cache.
	 *
	 *	@access		public
	 *	@param		string		$key		The unique key of this item in the cache.
	 *	@param		mixed		$default	Default value to return if the key does not exist.
	 *	@return		mixed		The value of the item from the cache, or $default in case of cache miss.
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value
	 *	@throws		SimpleCacheException				if reading data failed
	 */
	public function get( string $key, mixed $default = NULL ): mixed
	{
		$this->checkKey( $key );
		try{
			/** @var string|FALSE $data */
			$data	= $this->resource->get( $this->getKeyPrefix().$key );
			if( FALSE !== $data )
				return $this->decodeValue( $data );
			return $default;
		}
		catch( RedisException $e ){
			throw new SimpleCacheException( 'Failed to read data: '.$e->getMessage(), 0, $e );
		}
	}

	/**
	 * 	Determines whether an item is present in the cache.
	 *
	 *	NOTE: It is recommended that has() is only to be used for cache warming type purposes
	 *	and not to be used within your live applications operations for get/set, as this method
	 *	is subject to a race condition where your has() will return true and immediately after,
	 *	another script can remove it, making the state of your app out of date.
	 *
	 *	@access		public
	 *	@param		string		$key		The cache item key.
	 *	@return		boolean
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value
	 *	@throws		SimpleCacheException				if reading data failed
	 */
	public function has( string $key ): bool
	{
		$this->checkKey( $key );
		try{
			return 0 < (int) $this->resource->exists( $this->getKeyPrefix().$key );
		}
		catch( RedisException $e ){
			throw new SimpleCacheException( 'Failed to read data: '.$e->getMessage(), 0, $e );
		}
	}

	/**
	 *	Returns a list of all data pair keys.
	 *	@access		public
	 *	@return		array
	 */
	public function index(): array
	{
		$prefix		= $this->getKeyPrefix();
		$pattern	= addcslashes( $prefix, '*?[]\\' ).'*';
		$length		= strlen( $prefix );
		$list		= [];
		$iterator	= NULL;
		try{
			do{
				$keys	= $this->resource->scan( $iterator, $pattern, 1000 );
				if( FALSE === $keys )
					continue;
				foreach( $keys as $key ){
					$key	= substr( $key, $length );
					if( 1 === preg_match( $this->regexKey, $key ) )						//  skip keys not written by this adapter
						$list[]	= $key;
				}
			}
			while( 0 < (int) $iterator );
		}
		catch( RedisException $e ){
			throw new SimpleCacheException( 'Failed to read data: '.$e->getMessage(), 0, $e );
		}
		$list	= array_values( array_unique( $list ) );
		sort( $list );
		return $list;
	}

	/**
	 *	Persists data in the cache, uniquely referenced by a key with an optional expiration TTL time.
	 *
	 *	@access		public
	 *	@param		string					$key		The key of the item to store.
	 *	@param		mixed					$value		The value of the item to store. Must be serializable.
	 *	@param		DateInterval|int|NULL	$ttl		Optional. The TTL value of this item. If no value is sent and
	 *													the driver supports TTL then the library may set a default value
	 *													for it or let the driver take care of that.
	 *	@return		boolean		True on success and false on failure.
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value
	 *	@throws		SimpleCacheException				if writing data failed
	 *	@see		... Expiration Times
	 */
	public function set( string $key, mixed $value, DateInterval|int|null $ttl = NULL ): bool
	{
		$this->checkKey( $key );
		$ttl	= $this->getTtlInSeconds( $ttl );
		if( NULL !== $ttl && $ttl <= 0 ){													//  already expired
			$this->delete( $key );
			return TRUE;
		}

		$serial	= $this->encodeValue( $value );
		try{
			if( NULL !== $ttl )
				$result = $this->resource->setex( $this->getKeyPrefix().$key, $ttl, $serial );
			else
				$result = $this->resource->set( $this->getKeyPrefix().$key, $serial );
		}
		catch( RedisException $e ){
			throw new SimpleCacheException( 'Failed to write data: '.$e->getMessage(), 0, $e );
		}
		return (bool) $result;
	}

	/**
	 *	Sets context within storage.
	 *	@access		public
	 *	@param		string|NULL		$context		Context within storage
	 *	@return		static
	 *	@todo		remove inner delimiter
	 *	@todo		even better: use select(int database), but lacks string2int conversion
	 *	@throws		InvalidArgumentException		if given context is invalid
	 */
	public function setContext( ?string $context = NULL ): static
	{
		if( NULL === $context || '' === $context )
			$context	= '';
		if( 0 === preg_match( '/@\d+$/', $context ) )
			$context	.= '@0';

		if( 1 === preg_match( '/^(.+)?@(\d+)$/', $context, $matches ) ){
			$this->context	= $matches[1];
			$this->resource->select( (int) $matches[2] );
		} else {
			throw new InvalidArgumentException( 'Invalid context' );
		}

		return $this;
	}

	/**
	 *	Not implemented, yet.
	 *	Originally: Persists a set of key => value pairs in the cache, with an optional TTL.
	 *
	 *	@param		iterable				$values		A list of key => value pairs for a multiple-set operation.
	 *	@param		null|int|DateInterval	$ttl		Optional. The TTL value of this item. If no value is sent and
	 *													the driver supports TTL then the library may set a default value
	 *													for it or let the driver take care of that.
	 *	@return		bool		True on success and false on failure.
	 *	@throws		SimpleCacheInvalidArgumentException		if any of the $values are not a legal value
	 *	@throws		SimpleCacheException					if writing data failed
	 */
	public function setMultiple( iterable $values, DateInterval|int|null $ttl = NULL ): bool
	{
		$values	= $this->normalizeValues( $values );
		$ttl	= $this->getTtlInSeconds( $ttl );
		if( NULL !== $ttl ){
			$result	= TRUE;
			foreach( $values as $key => $value )
				$result	= $this->set( (string) $key, $value, $ttl ) && $result;
			return $result;
		}
		if( 0 === count( $values ) )
			return TRUE;
		$list	= [];
		foreach( $values as $key => $value )
			$list[$this->getKeyPrefix().$key]	= $this->encodeValue( $value );
		try{
			return (bool) $this->resource->mset( $list );
		}
		catch( RedisException $e ){
			throw new SimpleCacheException( 'Failed to write data: '.$e->getMessage(), 0, $e );
		}
	}

}
