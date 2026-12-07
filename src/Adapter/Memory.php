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
use CeusMedia\Cache\Encoder\Noop as NoopEncoder;
use CeusMedia\Cache\Encoder\Serial as SerialEncoder;
use CeusMedia\Cache\SimpleCache\Exception as SimpleCacheException;
use CeusMedia\Cache\SimpleCacheInterface;
use CeusMedia\Cache\SimpleCache\InvalidArgumentException as SimpleCacheInvalidArgumentException;
use DateInterval;

/**
 *	Volatile Memory Storage.
 *	Supports context.
 *	@category		Library
 *	@package		CeusMedia_Cache_Adapter
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class Memory extends AbstractAdapter implements SimpleCacheInterface
{
	/**	@var	array<int|string,array{0: string|NULL, 1: mixed, 2: int|NULL}>	$data	Map of keys and triples of used encoder class (NULL = not encoded), payload and expiration timestamp (NULL = never) */
	protected array $data				= [];

	/**	@var	array					$enabledEncoders	List of allowed encoder classes */
	protected array $enabledEncoders	= [
		JsonEncoder::class,
		NoopEncoder::class,
		SerialEncoder::class,
	];

	/**	@var	string|NULL				$encoder */
	protected ?string $encoder			= NoopEncoder::class;

	/**
	 *	Constructor.
	 *	@access		public
	 *	@param		mixed			$resource		No relevant for this adapter
	 *	@param		string|NULL		$context		Internal prefix for keys for separation
	 *	@param		integer|NULL	$expiration		Data lifetime in seconds or expiration timestamp
	 *	@return		void
	 */
	public function __construct( mixed $resource = NULL, ?string $context = NULL, ?int $expiration = NULL )		// @phpstan-ignore constructor.unusedParameter (same signature for all adapters, used by factory)
	{
		if( $context !== NULL )
			$this->setContext( $context );
		if( $expiration !== NULL )
			$this->setExpiration( $expiration );
	}

	/**
	 *	Wipes clean the cache's keys of current context, or of all contexts, if no context is set.
	 *	Entries of nested contexts are not removed, if a context is set.
	 *
	 *	@access		public
	 *	@return		bool		True on success and false on failure.
	 */
	public function clear(): bool
	{
		foreach( array_keys( $this->data ) as $fullKey )
			if( $this->isKeyToClear( (string) $fullKey ) )
				unset( $this->data[$fullKey] );
		return TRUE;
	}

	/**
	 *	Delete an item from the cache by its unique key.
	 *
	 *	@access		public
	 *	@param		string		$key		The unique cache key of the item to delete.
	 *	@return		boolean		True if the item was successfully removed (or was not existing). False if there was an error.
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value
	 */
	public function delete( string $key ): bool
	{
		$this->checkKey( $key );
		unset( $this->data[$this->getKeyPrefix().$key] );
		return TRUE;
	}

	/**
	 *	Deprecated alias of clear.
	 *	@access		public
	 *	@return		static
	 *	@deprecated	use clear instead
	 *	@codeCoverageIgnore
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
	 */
	public function get( string $key, mixed $default = NULL ): mixed
	{
		$this->checkKey( $key );
		if( !$this->isValidEntry( $this->getKeyPrefix().$key ) )
			return $default;
		[$encoder, $payload]	= $this->data[$this->getKeyPrefix().$key];
		if( NULL === $encoder )
			return $payload;
		/** @var callable $callable */
		$callable	= [$encoder, 'decode'];
		return call_user_func( $callable, $payload );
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
	 */
	public function has( string $key ): bool
	{
		$this->checkKey( $key );
		return $this->isValidEntry( $this->getKeyPrefix().$key );
	}

	/**
	 *	Returns a list of all data pair keys.
	 *	@access		public
	 *	@return		array
	 */
	public function index(): array
	{
		$list	= [];
		foreach( array_keys( $this->data ) as $fullKey ){
			$key	= $this->extractKeyOfContext( (string) $fullKey );
			if( NULL !== $key && $this->isValidEntry( (string) $fullKey ) )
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
	 */
	public function set( string $key, mixed $value, DateInterval|int|null $ttl = NULL ): bool
	{
		$this->checkKey( $key );
		$expiresAt	= $this->getExpiresAt( $ttl );
		if( $this->isExpiredAt( $expiresAt ) ){
			unset( $this->data[$this->getKeyPrefix().$key] );
			return TRUE;
		}
		$this->data[$this->getKeyPrefix().$key]	= $this->isRawMode()
			? [NULL, $value, $expiresAt]
			: [$this->encoder, $this->encodeValue( $value ), $expiresAt];
		return TRUE;
	}

	//  --  PROTECTED  --  //

	/**
	 *	Indicates whether an entry exists and is not expired. Removes expired entry.
	 *	@access		protected
	 *	@param		string		$fullKey		Key including context
	 *	@return		bool
	 */
	protected function isValidEntry( string $fullKey ): bool
	{
		if( !array_key_exists( $fullKey, $this->data ) )
			return FALSE;
		if( !$this->isExpiredAt( $this->data[$fullKey][2] ) )
			return TRUE;
		unset( $this->data[$fullKey] );
		return FALSE;
	}

	/**
	 *	Indicates whether values are stored as they are, without encoding.
	 *	This is the case for the Noop encoder (default) or no encoder at all.
	 *	Values keep their type, but objects are stored by reference.
	 *	@access		protected
	 *	@return		bool
	 */
	protected function isRawMode(): bool
	{
		return NULL === $this->encoder || NoopEncoder::class === $this->encoder;
	}
}
