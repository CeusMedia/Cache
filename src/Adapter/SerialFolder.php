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

use CeusMedia\Cache\Encoder\Igbinary as IgbinaryEncoder;
use CeusMedia\Cache\Encoder\JSON as JsonEncoder;
use CeusMedia\Cache\Encoder\Msgpack as MsgpackEncoder;
use CeusMedia\Cache\Encoder\Serial as SerialEncoder;
use CeusMedia\Cache\SimpleCache\Exception as SimpleCacheException;
use CeusMedia\Cache\SimpleCacheInterface;
use CeusMedia\Cache\SimpleCache\InvalidArgumentException as SimpleCacheInvalidArgumentException;
use CeusMedia\Common\FS\File\Editor as FileEditor;
use CeusMedia\Common\FS\Folder\Editor as FolderEditor;
use CeusMedia\Cache\Util\AtomicFile;
use DateInterval;
use DirectoryIterator;
use Throwable;

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_Adapter
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class SerialFolder extends AbstractAdapter implements SimpleCacheInterface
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

	/**	@var		string				$path			Path to Cache Files */
	protected string $path;

	/**
	 *	Constructor.
	 *	@access		public
	 *	@param		string			$resource		Path to Cache Files
	 *	@param		string|NULL		$context		Internal prefix for keys for separation
	 *	@param		integer|NULL	$expiration		Seconds until Pairs will be expired
	 *	@return		void
	 */
	public function __construct( $resource, ?string $context = NULL, ?int $expiration = NULL )
	{
		$resource	.= str_ends_with( $resource, "/" ) ? "" : "/";
		if( !file_exists( $resource ) )
			FolderEditor::createFolder( $resource );
		$this->path		= $resource;
		if( $context !== NULL )
			$this->setContext( $context );
		if( $expiration !== NULL )
			$this->setExpiration( $expiration );
	}

	/**
	 *	Removes all expired cache files (of all contexts).
	 *	@access		public
	 *	@param		int			$expires		Optional: also remove files older than this number of seconds
	 *	@return		integer		Number of removed files
	 *	@throws		SimpleCacheException	if a cache file is not readable
	 *	@codeCoverageIgnore
	 */
	public function cleanUp( int $expires = 0 ): int
	{
		$number	= 0;
		$edge	= time() - abs( $expires );
		foreach( $this->getCacheFiles() as $pathName ){
			clearstatcache( TRUE, $pathName );
			if( 0 !== $expires && filemtime( $pathName ) <= $edge ){
				$number	+= (int) @unlink( $pathName );
				continue;
			}
			[$isHit]	= $this->readEntry( $pathName );
			if( !$isHit && !file_exists( $pathName ) )
				$number++;
		}
		return $number;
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
		foreach( $this->getCacheFiles() as $fullKey => $pathName )
			if( $this->isKeyToClear( (string) $fullKey ) )
				@unlink( $pathName );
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
		$uri	= $this->getUriForKey( $key );
		return !file_exists( $uri ) || @unlink( $uri );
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
	 *	@throws		SimpleCacheInvalidArgumentException		if the $key string is not a legal value
	 *	@throws		SimpleCacheException					if reading data failed
	 */
	public function get( string $key, mixed $default = NULL ): mixed
	{
		$this->checkKey( $key );
		[$isHit, $value]	= $this->readEntry( $this->getUriForKey( $key ) );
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
		[$isHit]	= $this->readEntry( $this->getUriForKey( $key ) );
		return $isHit;
	}

	/**
	 *	Returns a list of all data pair keys.
	 *	@access		public
	 *	@return		array
	 */
	public function index(): array
	{
		$list	= [];
		foreach( $this->getCacheFiles() as $fullKey => $pathName ){
			$key	= $this->extractKeyOfContext( (string) $fullKey );
			if( NULL === $key )
				continue;
			[$isHit]	= $this->readEntry( $pathName );
			if( $isHit )
				$list[]	= $key;
		}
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
	 *	@throws		SimpleCacheInvalidArgumentException		if the $key string is not a legal value.
	 */
	public function set( string $key, mixed $value, DateInterval|int|null $ttl = NULL ): bool
	{
		$this->checkKey( $key );
		$uri		= $this->getUriForKey( $key );
		$expiresAt	= $this->getExpiresAt( $ttl );
		if( $this->isExpiredAt( $expiresAt ) ){
			@unlink( $uri );
			return TRUE;
		}
		try{
			AtomicFile::write( $uri, $this->encodeValue( $this->wrapValue( $value, $expiresAt ) ) );
			return TRUE;
		}
		catch( Throwable $t ){
			throw new SimpleCacheException( 'Writing data failed: '.$t->getMessage(), 0, $t );
		}
	}

	//  --  PROTECTED  --  //

	/**
	 *	Returns map of full keys (including context) and paths of all cache files.
	 *	Keys may be integers, since PHP converts numeric string keys.
	 *	@access		protected
	 *	@return		array<int|string,string>
	 */
	protected function getCacheFiles(): array
	{
		$list	= [];
		foreach( new DirectoryIterator( $this->path ) as $entry ){
			if( $entry->isDot() || $entry->isDir() || !str_ends_with( $entry->getFilename(), '.serial' ) )
				continue;
			$fullKey	= self::decodeFileName( substr( $entry->getFilename(), 0, -7 ) );
			if( NULL !== $fullKey )
				$list[$fullKey]	= $entry->getPathname();
		}
		return $list;
	}

	/**
	 *	Reads and unwraps a cache file.
	 *	Expired entries are removed, invalid files (e.g. of an older storage format) are kept, both are reported as miss.
	 *	@access		protected
	 *	@param		string		$uri		Path of cache file
	 *	@return		array{0: bool, 1: mixed}	Pair of hit flag and value
	 *	@throws		SimpleCacheException	if file is not readable
	 */
	protected function readEntry( string $uri ): array
	{
		if( !is_file( $uri ) )
			return [FALSE, NULL];
		try{
			$content	= FileEditor::load( $uri ) ?? '';
		}
		catch( Throwable $t ){
			throw new SimpleCacheException( 'Reading data failed: '.$t->getMessage(), 0, $t );
		}
		$envelope	= $this->decodeValueOrNull( $content );
		$entry	= $this->unwrapValue( $envelope );
		if( !$entry[0] && $this->isEnvelope( $envelope ) )
			@unlink( $uri );
		return $entry;
	}

	/**
	 *	Returns URI of Cache File from its Key.
	 *	The full key (with context) is encoded by URL safe base64, so file names contain no slashes.
	 *	@access		protected
	 *	@param		string		$key			Key of Cache File
	 *	@return		string
	 *	@throws		SimpleCacheInvalidArgumentException	if key (with context) is too long for a file name
	 */
	protected function getUriForKey( string $key ): string
	{
		$fileName	= self::encodeFileName( $this->getKeyPrefix().$key );
		//  255 bytes per file name, minus extension and suffix of temporary files written by AtomicFile
		if( strlen( $fileName ) > 255 - strlen( '.serial' ) - 17 )
			throw new SimpleCacheInvalidArgumentException( 'Key is too long for this adapter: '.$key );
		return $this->path.$fileName.'.serial';
	}

	/**
	 *	Encodes full key to file name by URL safe base64 without padding.
	 *	@access		protected
	 *	@static
	 *	@param		string		$fullKey
	 *	@return		string
	 */
	protected static function encodeFileName( string $fullKey ): string
	{
		return rtrim( strtr( base64_encode( $fullKey ), '+/', '-_' ), '=' );
	}

	/**
	 *	Decodes file name (without extension) to full key.
	 *	@access		protected
	 *	@static
	 *	@param		string		$fileName
	 *	@return		string|NULL		Full key or NULL, if file name is not a valid encoding
	 */
	protected static function decodeFileName( string $fileName ): ?string
	{
		$decoded	= base64_decode( strtr( $fileName, '-_', '+/' ), TRUE );
		if( FALSE === $decoded || self::encodeFileName( $decoded ) !== $fileName )
			return NULL;
		return $decoded;
	}

}
