<?php
/** @noinspection PhpMultipleClassDeclarationsInspection */
declare(strict_types=1);

/**
 *	....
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
use CeusMedia\Cache\Util\FileLock;
use CeusMedia\Common\FS\File\Editor as FileEditor;
use CeusMedia\Cache\Util\AtomicFile;
use DateInterval;
use Exception;

/**
 *	....
 *	Supports context.
 *	@category		Library
 *	@package		CeusMedia_Cache_Adapter
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class JsonFile extends AbstractAdapter implements SimpleCacheInterface
{
	/**	@var	FileEditor				$file */
	protected FileEditor $file;

	/**	@var	FileLock				$lock */
	protected FileLock $lock;

	/**	@var	string					$resource */
	protected string $resource;

	/**	@var	array					$enabledEncoders	List of allowed encoder classes */
	protected array $enabledEncoders	= [
		JsonEncoder::class,
	];

	/**	@var	string|NULL				$encoder */
	protected ?string $encoder			= JsonEncoder::class;

	public function __construct( string $resource, ?string $context = NULL, ?int $expiration = NULL )
	{
		$this->resource	= $resource;
		if( !file_exists( $resource ) )
			file_put_contents( $resource, $this->encodeValue( [] ) );
		$this->file	= new FileEditor( $resource );
		$this->lock	= new FileLock( $resource.'.lock' );
		$this->setContext( $context );
		if( $expiration !== NULL )
			$this->setExpiration( $expiration );
	}

	/**
	 *
	 *	@return		void
	 *	@codeCoverageIgnore
	 */
	public function cleanup(): void
	{
		$this->modify( static fn( array &$contexts ): bool => TRUE );						//  write removes expired entries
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
		if( NULL === $this->context )
			return $this->modify( static function( array &$contexts ): bool{
				$contexts	= [];
				return TRUE;
			} );
		$context	= $this->getStorageContext();
		return $this->modify( static function( array &$contexts ) use ( $context ): bool{
			unset( $contexts[$context] );
			return TRUE;
		} );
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
		$context	= $this->getStorageContext();
		return $this->modify( static function( array &$contexts ) use ( $context, $key ): bool{
			unset( $contexts[$context][$key] );
			return TRUE;
		} );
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
	 *	@throws		SimpleCacheInvalidArgumentException		if the $key string is not a legal value.
	 */
	public function get( string $key, mixed $default = NULL ): mixed
	{
		$this->checkKey( $key );
		[$isHit, $value]	= $this->readEntry( $key );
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
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value
	 */
	public function has( string $key ): bool
	{
		$this->checkKey( $key );
		return $this->readEntry( $key )[0];
	}

	/**
	 *	Returns a list of all data pair keys.
	 *	@access		public
	 *	@return		array
	 *	@throws		SimpleCacheException		if reading or writing data failed
	 */
	public function index(): array
	{
		$list	= [];
		foreach( $this->readContexts()[$this->getStorageContext()] ?? [] as $key => $entry )
			if( is_array( $entry ) && !$this->isExpiredEntry( $entry ) )
				$list[]	= (string) $key;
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
		if( is_resource( $value ) )
			throw new SimpleCacheInvalidArgumentException( 'Value must not be a resource' );
		$expiresAt	= $this->getExpiresAt( $ttl );
		if( $this->isExpiredAt( $expiresAt ) ){
			$this->delete( $key );
			return TRUE;
		}
		$context	= $this->getStorageContext();
		$entry		= [
			'value'		=> base64_encode( SerialEncoder::encode( [$value] ) ),
			'timestamp'	=> time(),
			'expires'	=> $expiresAt,
		];
		return $this->modify( static function( array &$contexts ) use ( $context, $key, $entry ): bool{
			$contexts[$context][$key]	= $entry;
			return TRUE;
		} );
	}

	/**
	 *	Sets context within storage.
	 *	@access		public
	 *	@param		string|NULL		$context		Context within storage
	 *	@return		SimpleCacheInterface
	 */
	public function setContext( ?string $context = NULL ): SimpleCacheInterface
	{
		return parent::setContext( '' === $context || 'default' === $context ? NULL : $context );
	}

	//  --  PROTECTED  --  //

	/**
	 *	Returns name of context within JSON structure, "default" for entries without context.
	 *	@access		protected
	 *	@return		string
	 */
	protected function getStorageContext(): string
	{
		return $this->context ?? 'default';
	}

	/**
	 *	@param		array		$entry
	 *	@return		bool
	 */
	protected function isExpiredEntry( array $entry ): bool
	{
		$expiresAt	= $entry['expires'] ?? NULL;
		if( NULL === $expiresAt || 0 === (int) $expiresAt )								//  no expiration
			return FALSE;
		return $this->isExpiredAt( (int) $expiresAt );
	}

	/**
	 *	Reads data, applies changes by callback and writes data, while file is locked.
	 *	Expired entries of all contexts are removed on write.
	 *	@access		protected
	 *	@param		callable(array): bool	$callback	Callback to change map of contexts and entries by reference
	 *	@return		bool		Result of callback
	 *	@throws		SimpleCacheException	if reading or writing data failed
	 */
	protected function modify( callable $callback ): bool
	{
		$this->lock->lock();
		try{
			$contexts	= $this->readContexts();
			$result		= $callback( $contexts );
			foreach( $contexts as $context => $entries ){
				foreach( $entries as $key => $entry )
					if( !is_array( $entry ) || $this->isExpiredEntry( $entry ) )
						unset( $contexts[$context][$key] );
				if( [] === $contexts[$context] )
					unset( $contexts[$context] );
			}
			AtomicFile::write( $this->resource, $this->encodeValue( $contexts ) );
			return $result;
		}
		catch( Exception $e ){
			throw new SimpleCacheException( 'Writing data failed: '.$e->getMessage(), 0, $e );
		}
		finally{
			$this->lock->unlock();
		}
	}

	/**
	 *	Reads map of contexts and their entries from file.
	 *	An empty or corrupt file is handled as empty cache, so it will be repaired on next write.
	 *	@access		protected
	 *	@return		array<int|string,array<int|string,mixed>>	Keys may be integers, since PHP converts numeric string keys
	 *	@throws		SimpleCacheException	if file is not readable
	 */
	protected function readContexts(): array
	{
		try{
			$content	= $this->file->readString() ?? '';
		}
		catch( Exception $e ){
			throw new SimpleCacheException( 'Reading data failed: '.$e->getMessage(), 0, $e );
		}
		$contexts	= $this->decodeValueOrNull( $content );
		return is_array( $contexts ) ? $contexts : [];
	}

	/**
	 *	Reads and decodes an entry of current context. Expired or invalid entries are reported as miss.
	 *	Values are decoded by Serial encoder, so restrictions by Serial::setAllowedClasses() apply.
	 *	@access		protected
	 *	@param		string		$key
	 *	@return		array{0: bool, 1: mixed}	Pair of hit flag and value
	 *	@throws		SimpleCacheException	if file is not readable
	 */
	protected function readEntry( string $key ): array
	{
		$entry	= $this->readContexts()[$this->getStorageContext()][$key] ?? NULL;
		if( !is_array( $entry ) || $this->isExpiredEntry( $entry ) || !is_string( $entry['value'] ?? NULL ) )
			return [FALSE, NULL];
		$serial	= base64_decode( $entry['value'], TRUE );
		if( FALSE === $serial )																//  e.g. old storage format
			return [FALSE, NULL];
		set_error_handler( static fn(): bool => TRUE );
		try{
			$wrapper	= SerialEncoder::decode( $serial );
		}
		catch( \Throwable ){
			$wrapper	= NULL;
		}
		finally{
			restore_error_handler();
		}
		if( !is_array( $wrapper ) || !array_key_exists( 0, $wrapper ) )
			return [FALSE, NULL];
		return [TRUE, $wrapper[0]];
	}
}
