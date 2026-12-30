<?php /** @noinspection PhpComposerExtensionStubsInspection */
/** @noinspection PhpMultipleClassDeclarationsInspection */
declare(strict_types=1);

/**
 *	Cache storage adapter for memcache.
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
use Memcache as MemcacheClient;

/**
 *	Cache storage adapter for memcache.
 *	Supports context.
 *	@category		Library
 *	@package		CeusMedia_Cache_Adapter
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class Memcache extends AbstractAdapter implements SimpleCacheInterface
{
	/**	@var	MemcacheClient	$resource */
	protected MemcacheClient $resource;

	/**	@var	string					$host */
	protected string $host				= 'localhost';

	/**	@var	int						$port */
	protected int $port					= 11211;

	/**	@var	array					$enabledEncoders	List of allowed encoder classes */
	protected array $enabledEncoders	= [
		IgbinaryEncoder::class,
		JsonEncoder::class,
		MsgpackEncoder::class,
		SerialEncoder::class,
	];

	/**	@var	string|NULL				$encoder */
	protected ?string $encoder			= SerialEncoder::class;

	/**	@var	int						Maximum length of keys in memcache, in bytes */
	protected const MAX_KEY_LENGTH		= 250;

	/**	@var	int						Maximum expiration in seconds, which is taken as relative by memcached (30 days) */
	protected const MAX_RELATIVE_EXPIRATION	= 2592000;

	/**
	 *	Constructor.
	 *	@access		public
	 *	@param		string			$resource		Memcache server hostname and port, eg. 'localhost:11211' (default)
	 *	@param		string|NULL		$context		Internal prefix for keys for separation
	 *	@param		integer|NULL	$expiration		Data lifetime in seconds or expiration timestamp
	 *	@return		void
	 *	@throws		SupportException				if memcache is not supported, PHP module not installed
	 *	@throws		SimpleCacheException			if reading or writing data failed
	 */
	public function __construct( $resource = NULL, ?string $context = NULL, ?int $expiration = NULL )
	{
		if( !class_exists( MemcacheClient::class ) )
			throw new SupportException( 'No memcache support found' );

		$resource = $resource ?? 'localhost:11211';
		if( 0 === preg_match( '#^[a-z0-9]+://#i', $resource ) )
			$resource	= 'schema://'.$resource;

		$url	= new URL( $resource.'/' );
		if( '' !== $url->getHost() )
			$this->host = $url->getHost();

		if( 0 !== (int) $url->getPort() )
			$this->port = (int) $url->getPort();

		$this->resource = new MemcacheClient;
		$this->resource->addServer( $this->host, $this->port );
		if( $context !== NULL )
			$this->setContext( $context );
		if( $expiration !== NULL )
			$this->setExpiration( $expiration );
	}

	/**
	 *	Wipes clean the cache's keys of current context, or of all contexts, if no context is set.
	 *	Instead of flushing the whole server (and data of other applications), a namespace version
	 *	is increased: the global one without context, the one of the context otherwise.
	 *	Old entries become unreachable and will be evicted by memcache.
	 *
	 *	@access		public
	 *	@return		bool		True on success and false on failure.
	 *	@throws		SimpleCacheException	if reading or writing data failed
	 */
	public function clear(): bool
	{
		$namespaceKey	= $this->getNamespaceKey();
		if( 0 < $this->resource->increment( $namespaceKey ) )					//  returns FALSE, if key is not existing
			return TRUE;
		return $this->resource->set( $namespaceKey, $this->createNamespaceVersion() );
	}

	/**
	 *	Delete an item from the cache by its unique key.
	 *
	 *	@access		public
	 *	@param		string		$key		The unique cache key of the item to delete.
	 *	@return		boolean		True if the item was successfully removed (or was not existing). False if there was an error.
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value.
	 *	@throws		SimpleCacheException				if deleting data failed
	 */
	public function delete( string $key ): bool
	{
		$this->checkKey( $key );
		$this->resource->delete( $this->getStorageKey( $key ) );						//  FALSE, if key is not existing
		return TRUE;
	}

	/**
	 *	Deprecated alias of clear.
	 *	@access		public
	 *	@return		static
	 *	@deprecated	use clear instead
	 *	@codeCoverageIgnore
	 *	@throws		SimpleCacheException	if deleting data failed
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
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value.
	 */
	public function get( string $key, mixed $default = NULL ): mixed
	{
		$this->checkKey( $key );
		$data	= $this->resource->get( $this->getStorageKey( $key ) );
		if( !is_string( $data ) )
			return $default;
		return $this->decodeValue( $data );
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
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value.
	 */
	public function has( string $key ): bool
	{
		$this->checkKey( $key );
		return is_string( $this->resource->get( $this->getStorageKey( $key ) ) );
	}

	/**
	 *	Returns a list of keys of current context.
	 *	Best effort only: Memcache has no reliable way to list keys, so this uses "stats cachedump",
	 *	which may be limited or disabled by the server. Do not rely on it for application logic.
	 *	@access		public
	 *	@return		array<string>
	 *	@throws		SimpleCacheException		if connecting to server failed
	 */
	public function index(): array
	{
		$prefix	= $this->getNamespacePrefix();
		$length	= strlen( $prefix );
		$list	= [];
		foreach( $this->loadKeys() as $fullKey ){
			if( !str_starts_with( $fullKey, $prefix ) )
				continue;
			$key	= substr( $fullKey, $length );
			if( 1 === preg_match( $this->regexKey, $key ) && is_string( $this->resource->get( $fullKey ) ) )
				$list[]	= $key;
		}
		$list	= array_values( array_unique( $list ) );
		sort( $list );
		return $list;
	}
	/**
	 *	Returns list of all keys stored on server.
	 *	Uses "lru_crawler metadump all" (memcached 1.4.31+), which lists all items.
	 *	Falls back to "stats cachedump", which lists items of the cold LRU only (since memcached 1.5), so recently written items may be missing.
	 *	@access		protected
	 *	@return		array<string>
	 *	@throws		SimpleCacheException		if connecting to server failed
	 */
	protected function loadKeys(): array
	{
		$dump	= $this->sendMemcacheCommand( 'lru_crawler metadump all' );
		if( 1 === preg_match( '/^key=/', $dump ) || "END\r\n" === $dump ){
			preg_match_all( '/^key=(\S+) /m', $dump, $items );
			return array_map( 'rawurldecode', $items[1] );
		}

		//  fallback for old servers or if crawler is busy
		$list	= [];
		$slabs	= [];
		$string	= $this->sendMemcacheCommand( 'stats items' );
		foreach( explode( "\r\n", $string ) as $line ){
			if( 1 !== preg_match( '/^STAT items:(\d+):number \d+$/', trim( $line ), $matches ) )
				continue;
			if( in_array( $matches[1], $slabs, TRUE ) )
				continue;
			$slabs[]	= $matches[1];
			$dump		= $this->sendMemcacheCommand( 'stats cachedump '.$matches[1].' 0' );		//  0 = no limit
			preg_match_all( '/^ITEM (\S+) /m', $dump, $items );
			$list		= array_merge( $list, $items[1] );
		}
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
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value.
	 *	@see		https://www.php.net/manual/en/memcached.expiration.php Expiration Times
	 */
	public function set( string $key, mixed $value, DateInterval|int|null $ttl = NULL ): bool
	{
		$this->checkKey( $key );
		$ttl		= $this->getTtlInSeconds( $ttl );
		if( NULL !== $ttl && $ttl <= 0 ){													//  already expired
			$this->delete( $key );
			return TRUE;
		}
		$expiresAt	= $this->getMemcacheExpiration( $ttl ?? 0 );
		return $this->resource->set( $this->getStorageKey( $key ), $this->encodeValue( $value ), 0, $expiresAt );
	}

	/**
	 *	Sets context within storage.
	 *	@access		public
	 *	@param		string|NULL		$context		Context within storage
	 *	@return		static
	 *	@todo		remove inner delimiter
	 *	@throws		SimpleCacheException			if reading or writing data failed
	 */
	public function setContext( ?string $context = NULL ): static
	{
		if( NULL !== $context && 1 === preg_match( '/[\s\x00-\x1F\x7F]/', $context ) )
			throw new SimpleCacheInvalidArgumentException( 'Invalid context (memcache does not allow whitespace or control characters): '.$context );
		if( NULL !== $context && 0 !== strlen( $context ) && !str_ends_with( $context, ':' ) )
			$context	.= ':';
		$this->context	= '' !== $context ? $context : NULL;
		return $this;
	}

	/**
	 *	Creates initial version of a context namespace.
	 *	@access		protected
	 *	@return		int
	 */
	protected function createNamespaceVersion(): int
	{
		//  start with a time based value, so an evicted version key will not bring back old entries
		return (int) ( microtime( TRUE ) * 1000 ) % 1000000000;
	}

	/**
	 *	Returns key storing the namespace version of current context.
	 *	@access		protected
	 *	@return		string
	 */
	protected function getNamespaceKey(): string
	{
		return '__namespace:'.$this->getKeyPrefix();										//  without context: global namespace
	}

	/**
	 *	Returns key in memcache, built from namespace prefix and key.
	 *	@access		protected
	 *	@param		string		$key
	 *	@return		string
	 *	@throws		SimpleCacheInvalidArgumentException	if key is too long for memcache
	 *	@throws		SimpleCacheException				if memcache is not available
	 */
	protected function getStorageKey( string $key ): string
	{
		$storageKey	= $this->getNamespacePrefix().$key;
		if( strlen( $storageKey ) > self::MAX_KEY_LENGTH )
			throw new SimpleCacheInvalidArgumentException( 'Key is too long for memcache (max '.self::MAX_KEY_LENGTH.' bytes including context and namespace): '.$key );
		return $storageKey;
	}

	/**
	 *	Returns prefix for keys in memcache, built from global namespace version, context and its namespace version.
	 *	The versions are increased by clear(), so all entries of a context (or of all contexts) become unreachable at once.
	 *	@access		protected
	 *	@return		string
	 *	@throws		SimpleCacheException	if memcache is not available
	 */
	protected function getNamespacePrefix(): string
	{
		$global	= 'g'.$this->getNamespaceVersion( '__namespace:' ).':';
		if( '' === $this->getKeyPrefix() )
			return $global;
		return $global.$this->getKeyPrefix().'v'.$this->getNamespaceVersion( $this->getNamespaceKey() ).':';
	}

	/**
	 *	Returns current version of a namespace, creates it if not existing.
	 *	@access		protected
	 *	@param		string		$namespaceKey
	 *	@return		string
	 *	@throws		SimpleCacheException	if memcache is not available
	 */
	protected function getNamespaceVersion( string $namespaceKey ): string
	{
		$version		= @$this->resource->get( $namespaceKey );						//  notice on connection failure, handled below
		if( !is_numeric( $version ) ){
			@$this->resource->add( $namespaceKey, $this->createNamespaceVersion() );
			$version	= @$this->resource->get( $namespaceKey );
			if( !is_numeric( $version ) )
				throw new SimpleCacheException( 'Memcache is not available' );
		}
		return (string) $version;
	}

	/**
	 *	Converts a TTL in seconds to the expiration value expected by Memcache.
	 *	Memcache interprets 0 as "never expires", values up to 30 days as relative seconds
	 *	and larger values as unix timestamp. Relative seconds are used where possible, since memcached
	 *	uses its own clock with a resolution of one second: an absolute timestamp just a second ahead
	 *	could be taken as expired immediately.
	 *	@access		protected
	 *	@param		int			$ttl		TTL in seconds, 0 for no expiration
	 *	@return		int
	 */
	protected function getMemcacheExpiration( int $ttl ): int
	{
		if( $ttl <= 0 )
			return 0;
		return $ttl <= self::MAX_RELATIVE_EXPIRATION ? $ttl : time() + $ttl;
	}

	/**
	 *	Sends command to memache daemon using a socket connection.
	 *	Taken directly from memcache PECL source
	 *	@access		protected
	 *	@param		string		$command			Memcache command to send directly
	 *	@return		string
	 *	@see		http://pecl.php.net/package/memcache
	 *	@throws		SimpleCacheException			if reading or writing data failed
	 */
	protected function sendMemcacheCommand( string $command ): string
	{
		$socket = @fsockopen( $this->host, $this->port );
		if( FALSE === $socket )
			throw new SimpleCacheException( 'Can\'t connect to: '.$this->host.':'.$this->port );
		fwrite( $socket, $command."\r\n" );
		$buffer	= '';
		while( !feof( $socket ) ){
			$line	= fgets( $socket );
			if( FALSE === $line )
				break;
			$buffer .= $line;
			if( 1 === preg_match( '/^(END|DELETED|NOT_FOUND|OK|ERROR|CLIENT_ERROR.*|SERVER_ERROR.*)\r\n$/', $line ) )
				break;
		}
		fclose( $socket );
		return $buffer;
	}
}
