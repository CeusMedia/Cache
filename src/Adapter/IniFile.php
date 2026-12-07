<?php
/** @noinspection PhpMultipleClassDeclarationsInspection */
declare(strict_types=1);

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_Adapter
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\Adapter;

use CeusMedia\Cache\Encoder\JSON as JsonEncoder;
use CeusMedia\Cache\Encoder\Serial as SerialEncoder;
use CeusMedia\Cache\SimpleCache\Exception as SimpleCacheException;
use CeusMedia\Cache\SimpleCacheInterface;
use CeusMedia\Cache\SimpleCache\InvalidArgumentException as SimpleCacheInvalidArgumentException;
use CeusMedia\Common\FS\File\Reader as FileReader;
use CeusMedia\Cache\Util\AtomicFile;
use CeusMedia\Cache\Util\FileLock;
use DateInterval;
use Throwable;

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_Adapter
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class IniFile extends AbstractAdapter implements SimpleCacheInterface
{
	/**	@var	array					$enabledEncoders	List of allowed encoder classes */
	protected array $enabledEncoders	= [
		JsonEncoder::class,
		SerialEncoder::class,
	];

	/**	@var	string|NULL				$encoder */
	protected ?string $encoder			= SerialEncoder::class;

	/**	@var	string		Prefix of values stored base64 encoded, since they contain line breaks */
	protected const PREFIX_BASE64	= 'base64:';

	/**	@var	string		$resource */
	protected string $resource;

	/**	@var	FileLock	$lock */
	protected FileLock $lock;

	/**
	 *	@param		string			$resource
	 *	@param		string|null		$context
	 *	@param		int|null		$expiration
	 *	@throws		SimpleCacheException
	 */
	public function __construct( $resource, ?string $context = NULL, ?int $expiration = NULL )
	{
		$this->resource	= $resource;
		$this->lock		= new FileLock( $resource.'.lock' );
		if( NULL !== $context )
			$this->setContext( $context );
		if( NULL !== $expiration )
			$this->setExpiration( $expiration );

		if( !file_exists( $resource ) )
			touch( $resource );
		$this->read();
	}

	/**
	 *	Wipes clean the cache's keys of current context, or of all contexts, if no context is set.
	 *	Entries of nested contexts are not removed, if a context is set.
	 *
	 *	@access		public
	 *	@return		bool		True on success and false on failure.
	 *	@throws		SimpleCacheException		if clearing data failed
	 */
	public function clear(): bool
	{
		return $this->modify( function( array &$data ): bool{
			foreach( array_keys( $data ) as $fullKey )
				if( $this->isKeyToClear( (string) $fullKey ) )
					unset( $data[$fullKey] );
			return TRUE;
		}, FALSE );
	}

	/**
	 *	Delete an item from the cache by its unique key.
	 *
	 *	@access		public
	 *	@param		string		$key		The unique cache key of the item to delete.
	 *	@return		boolean		True if the item was successfully removed (or was not existing). False if there was an error.
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value
	 *	@throws		SimpleCacheException				if writing data failed
	 */
	public function delete( string $key ): bool
	{
		$this->checkKey( $key );
		$fullKey	= $this->getKeyPrefix().$key;
		return $this->modify( static function( array &$data ) use ( $fullKey ): bool{
			unset( $data[$fullKey] );
			return TRUE;
		} );
	}

	/**
	 *	Not implemented, yet.
	 *	Originally: Deletes multiple cache items in a single operation.
	 *
	 *	@param		iterable	$keys		A list of string-based keys to be deleted.
	 *	@return		boolean		True if the items were successfully removed. False if there was an error.
	 *	@throws		SimpleCacheInvalidArgumentException	if any of the $keys are not a legal value
	 *	@throws		SimpleCacheException				if writing data failed
	 */
	public function deleteMultiple( iterable $keys ): bool
	{
		$keys	= $this->normalizeKeys( $keys );
		$prefix	= $this->getKeyPrefix();
		$this->modify( static function( array &$data ) use ( $keys, $prefix ): bool{
			foreach( $keys as $key )
				unset( $data[$prefix.$key] );
			return TRUE;
		} );
		return TRUE;
	}

	/**
	 *	Fetches a value from the cache.
	 *
	 *	@access		public
	 *	@param		string		$key		The unique key of this item in the cache.
	 *	@param		mixed		$default	Default value to return if the key does not exist.
	 *	@return		mixed		The value of the item from the cache, or $default in case of cache miss.
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value
	 *	@throws		SimpleCacheException				if reading data failed.
	 */
	public function get( string $key, mixed $default = NULL ): mixed
	{
		$this->checkKey( $key );
		[$isHit, $value]	= $this->unwrapValue( $this->read()[$this->getKeyPrefix().$key] ?? NULL );
		return $isHit ? $value : $default;
	}

	/**
	 *	Not implemented, yet.
	 *	Originally: Obtains multiple cache items by their unique keys.
	 *
	 *	@param		iterable	$keys		A list of keys that can obtained in a single operation.
	 *	@param		mixed		$default	Default value to return for keys that do not exist.
	 *	@return		array<string,mixed>		A list of key => value pairs. Cache keys that do not exist or are stale will have $default as value.
	 *	@throws		SimpleCacheInvalidArgumentException	if any of the $keys are not a legal value
	 *	@throws		SimpleCacheException				if reading data
	 */
	public function getMultiple( iterable $keys, mixed $default = NULL ): array
	{
		$keys	= $this->normalizeKeys( $keys );
		$data	= $this->read();
		$list	= [];
		foreach( $keys as $key ){
			[$isHit, $value]	= $this->unwrapValue( $data[$this->getKeyPrefix().$key] ?? NULL );
			$list[$key]	= $isHit ? $value : $default;
		}
		return $list;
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
		return $this->unwrapValue( $this->read()[$this->getKeyPrefix().$key] ?? NULL )[0];
	}

	/**
	 *	Returns a list of all data pair keys.
	 *	@access		public
	 *	@return		array
	 *	@throws		SimpleCacheException				if reading data failed
	 */
	public function index(): array
	{
		$list	= [];
		foreach( $this->read() as $fullKey => $envelope ){
			$key	= $this->extractKeyOfContext( (string) $fullKey );
			if( NULL !== $key && $this->unwrapValue( $envelope )[0] )
				$list[]	= $key;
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
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value
	 *	@throws		SimpleCacheException				if writing data failed
	 */
	public function set( string $key, mixed $value, DateInterval|int|null $ttl = NULL ): bool
	{
		return $this->setMultiple( [$key => $value], $ttl );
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
	 *	@throws		SimpleCacheInvalidArgumentException	if any of the given keys is invalid
	 *	@throws		SimpleCacheException				if writing data failed
	 */
	public function setMultiple( iterable $values, DateInterval|int|null $ttl = NULL ): bool
	{
		$values		= $this->normalizeValues( $values );
		$expiresAt	= $this->getExpiresAt( $ttl );
		$prefix		= $this->getKeyPrefix();
		return $this->modify( function( array &$data ) use ( $values, $expiresAt, $prefix ): bool{
			foreach( $values as $key => $value ){
				if( $this->isExpiredAt( $expiresAt ) )
					unset( $data[$prefix.$key] );
				else
					$data[$prefix.$key]	= $this->wrapValue( $value, $expiresAt );
			}
			return TRUE;
		} );
	}

	//  --  PROTECTED  --  //

	/**
	 *	@return		array
	 *	@throws		SimpleCacheException		if reading data failed
	 */
	protected function read(): array
	{
		try{
			$content	= FileReader::load( $this->resource );
		}
		catch( Throwable $t ){
			throw new SimpleCacheException( 'Reading data failed: '.$t->getMessage(), 0, $t );
		}
		$data	= [];
		$list	= trim( $content ?? '' );
		if( '' !== $list ){
			$lines	= preg_split( "/\r?\n/", $list );
			if( FALSE !== $lines ){
				foreach( $lines as $line ){
					$parts	= preg_split( '/\s*=\s*/', $line, 2, PREG_SPLIT_NO_EMPTY );
					if( FALSE !== $parts && 2 === count( $parts ) )
						$data[trim( $parts[0] )]	= $this->decodeValueOrNull( $this->unescapeLine( trim( $parts[1] ) ) );
				}
			}
		}
		return $data;
	}

	/**
	 *	@param		array		$data
	 *	@param		bool		$strict
	 *	@return		bool
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value
	 *	@throws		SimpleCacheException				if writing data failed
	 */
	protected function write( array $data, bool $strict = TRUE ): bool
	{
		$data	= $this->removeExpired( $data );
		$list	= [];
		foreach( $data as $dataKey => $dataValue )
			$list[]	= $dataKey.'='.$this->escapeLine( $this->encodeValue( $dataValue ) );
		$content	= join( "\n", $list );
		try{
			AtomicFile::write( $this->resource, $content );
		}
		catch( Throwable $t ){
			if( $strict )
				throw new SimpleCacheException( 'Writing data failed: '.$t->getMessage(), 0, $t );
			return FALSE;
		}
		return TRUE;
	}

	/**
	 *	Encodes value using set encoder, but JSON without pretty print, to keep it on one line.
	 *	@access		protected
	 *	@param		mixed		$value		Decoded value
	 *	@return		string		Encoded value
	 */
	protected function encodeValue( mixed $value ): string
	{
		if( JsonEncoder::class === $this->encoder )
			return json_encode( $value, JSON_THROW_ON_ERROR );
		return parent::encodeValue( $value );
	}

	/**
	 *	Makes sure an encoded value fits into one line.
	 *	Values containing line breaks (e.g. serialized strings) are base64 encoded with prefix.
	 *	This prefix cannot collide with values encoded by JSON or Serial encoder.
	 *	@access		protected
	 *	@param		string		$value		Encoded value
	 *	@return		string		Value safe to be stored in one line
	 */
	protected function escapeLine( string $value ): string
	{
		if( strpbrk( $value, "\r\n" ) === FALSE )
			return $value;
		return self::PREFIX_BASE64.base64_encode( $value );
	}

	/**
	 *	Reverts escapeLine.
	 *	@access		protected
	 *	@param		string		$value		Value read from line
	 *	@return		string		Encoded value
	 */
	protected function unescapeLine( string $value ): string
	{
		if( !str_starts_with( $value, self::PREFIX_BASE64 ) )
			return $value;
		$decoded	= base64_decode( substr( $value, strlen( self::PREFIX_BASE64 ) ), TRUE );
		return FALSE !== $decoded ? $decoded : '';										//  corrupt line will be a cache miss
	}

	/**
	 *	Reads data, applies changes by callback and writes data, while file is locked.
	 *	The callback receives the data map by reference and returns the result.
	 *	@access		protected
	 *	@param		callable(array): bool	$callback	Callback to change data map by reference
	 *	@param		bool		$strict		Flag: throw exception if writing failed
	 *	@return		bool		Result of callback, FALSE if writing failed
	 *	@throws		SimpleCacheException	if reading or writing data failed
	 */
	protected function modify( callable $callback, bool $strict = TRUE ): bool
	{
		$this->lock->lock();
		try{
			$data	= $this->read();
			$result	= $callback( $data );
			return $this->write( $data, $strict ) && $result;
		}
		finally{
			$this->lock->unlock();
		}
	}
}
