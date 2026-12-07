<?php
/** @noinspection PhpMultipleClassDeclarationsInspection */
declare(strict_types=1);

/**
 *	Volatile Memory Storage.
 *	Supports context.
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
use CeusMedia\Common\Net\HTTP\PartitionSession as HttpPartitionSession;
use CeusMedia\Common\Net\HTTP\Session as HttpSession;
use DateInterval;

/**
 *	Volatile Memory Storage.
 *	Supports context.
 *	@category		Library
 *	@package		CeusMedia_Cache_Adapter
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class Session extends AbstractAdapter implements SimpleCacheInterface
{
	/**	@var	string|NULL				$encoder */
	protected ?string $encoder			= SerialEncoder::class;

	/**	@var	array					$enabledEncoders	List of allowed encoder classes */
	protected array $enabledEncoders	= [
		JsonEncoder::class,
		SerialEncoder::class,
	];

	/**	@var	HttpSession|HttpPartitionSession	$resource */
	protected HttpSession|HttpPartitionSession		$resource;

	/**
	 *	Constructor.
	 *	@access		public
	 *	@param		HttpSession|HttpPartitionSession|array|string	$resource		Session object or list of partition name (optional) and session name (default: sid) or string PARTITION[@SESSION]
	 *	@param		string|NULL					$context		Internal prefix for keys for separation
	 *	@param		integer|NULL				$expiration		Data lifetime in seconds or expiration timestamp
	 *	@return		void
	 */
	public function __construct( $resource, ?string $context = NULL, ?int $expiration = NULL )
	{
		if( $resource instanceof HttpSession || $resource instanceof HttpPartitionSession )
			$this->resource	= $resource;
		else{
			if( is_string( $resource ) )
				$resource		= explode( "@", $resource );
			$partitionName	= (string) ( $resource[0] ?? '' );
			$sessionName	= (string) ( $resource[1] ?? 'sid' );
			if( '' !== $partitionName )
				$this->resource		= new HttpPartitionSession( $partitionName, $sessionName );
			else
				$this->resource		= new HttpSession( $sessionName );
		}
		if( $context !== NULL )
			$this->setContext( $context );
		if( $expiration !== NULL )
			$this->setExpiration( $expiration );
	}

	/**
	 *	Wipes clean the cache's keys of current context (or of all contexts, if no context is set).
	 *	Only entries written by this cache are removed, other data of the session is kept.
	 *
	 *	@access		public
	 *	@return		bool		True on success and false on failure.
	 *	@throws		SimpleCacheException	if reading or writing data failed
	 */
	public function clear(): bool
	{
		foreach( $this->resource->getKeys() as $fullKey ){
			$fullKey	= (string) $fullKey;
			if( $this->isKeyToClear( $fullKey ) && $this->isCacheEntry( $fullKey ) )
				$this->resource->remove( $fullKey );
		}
		return TRUE;
	}

	/**
	 *	Delete an item from the cache by its unique key.
	 *
	 *	@access		public
	 *	@param		string		$key		The unique cache key of the item to delete.
	 *	@return		boolean		True if the item was successfully removed (or was not existing). False if there was an error.
	 *	@throws		SimpleCacheInvalidArgumentException		if the $key string is not a legal value.
	 */
	public function delete( string $key ): bool
	{
		$this->checkKey( $key );
		$this->resource->remove( $this->getKeyPrefix().$key );
		return TRUE;
	}

	/**
	 *	Not implemented, yet.
	 *	Originally: Deletes multiple cache items in a single operation.
	 *
	 *	@param		iterable	$keys		A list of string-based keys to be deleted.
	 *	@return		boolean		True if the items were successfully removed. False if there was an error.
	 *	@throws		SimpleCacheInvalidArgumentException		if any of the $keys are not a legal value
	 */
	public function deleteMultiple( iterable $keys ): bool
	{
		foreach( $this->normalizeKeys( $keys ) as $key )
			$this->delete( $key );
		return TRUE;
	}

	/**
	 *	Deprecated alias of clear.
	 *	@access		public
	 *	@return		static
	 *	@deprecated	use clear instead
	 *	@codeCoverageIgnore
	 *	@throws		SimpleCacheException	if reading or writing data failed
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
	 *	@throws		SimpleCacheInvalidArgumentException		if the $key string is not a legal value.
	 */
	public function get( string $key, mixed $default = NULL ): mixed
	{
		$this->checkKey( $key );
		[$isHit, $value]	= $this->readEntry( $this->getKeyPrefix().$key );
		return $isHit ? $value : $default;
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
	 *	@throws		SimpleCacheInvalidArgumentException		if the $key string is not a legal value.
	 */
	public function has( string $key ): bool
	{
		$this->checkKey( $key );
		return $this->readEntry( $this->getKeyPrefix().$key )[0];
	}

	/**
	 *	Returns empty list since there is no stored data.
	 *	@access		public
	 *	@return		array
	 */
	public function index(): array
	{
		$list	= [];
		foreach( $this->resource->getKeys() as $fullKey ){
			$key	= $this->extractKeyOfContext( (string) $fullKey );
			if( NULL !== $key && $this->readEntry( (string) $fullKey )[0] )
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
	 *	@throws		SimpleCacheInvalidArgumentException		if the $key string is not a legal value.
	 */
	public function set( string $key, mixed $value, DateInterval|int|null $ttl = NULL ): bool
	{
		$this->checkKey( $key );
		$expiresAt	= $this->getExpiresAt( $ttl );
		if( $this->isExpiredAt( $expiresAt ) ){
			$this->resource->remove( $this->getKeyPrefix().$key );
			return TRUE;
		}
		return $this->resource->set( $this->getKeyPrefix().$key, $this->encodeValue( $this->wrapValue( $value, $expiresAt ) ) );
	}


	//  --  PROTECTED  --  //

	/**
	 *	Indicates whether a session entry has been written by this cache (and is not other data of the session).
	 *	@access		protected
	 *	@param		string		$fullKey		Key including context
	 *	@return		bool
	 */
	protected function isCacheEntry( string $fullKey ): bool
	{
		$content	= $this->resource->get( $fullKey );
		return is_string( $content ) && $this->isEnvelope( $this->decodeValueOrNull( $content ) );
	}

	/**
	 *	Reads and unwraps a session entry. Expired entries are removed.
	 *	@access		protected
	 *	@param		string		$fullKey		Key including context
	 *	@return		array{0: bool, 1: mixed}	Pair of hit flag and value
	 */
	protected function readEntry( string $fullKey ): array
	{
		if( !$this->resource->has( $fullKey ) )
			return [FALSE, NULL];
		$content	= $this->resource->get( $fullKey );
		$envelope	= is_string( $content ) ? $this->decodeValueOrNull( $content ) : NULL;
		$entry		= $this->unwrapValue( $envelope );
		if( !$entry[0] && $this->isEnvelope( $envelope ) )
			$this->resource->remove( $fullKey );
		return $entry;
	}
}
