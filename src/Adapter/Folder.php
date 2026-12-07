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

use CeusMedia\Cache\Encoder\Igbinary as IgbinaryEncoder;
use CeusMedia\Cache\Encoder\JSON as JsonEncoder;
use CeusMedia\Cache\Encoder\Msgpack as MsgpackEncoder;
use CeusMedia\Cache\Encoder\Serial as SerialEncoder;
use CeusMedia\Cache\SimpleCache\Exception as SimpleCacheException;
use CeusMedia\Cache\SimpleCacheInterface;
use CeusMedia\Cache\SimpleCache\InvalidArgumentException as SimpleCacheInvalidArgumentException;
use CeusMedia\Common\Exception\IO as IoException;
use CeusMedia\Common\FS\File\Editor as FileEditor;
use CeusMedia\Common\FS\Folder\Editor as FolderEditor;
use CeusMedia\Common\FS\Folder\RecursiveIterator as RecursiveFolderIterator;
use CeusMedia\Cache\Util\AtomicFile;
use DateInterval;
use DirectoryIterator;
use RuntimeException;

/**
 *	....
 *	Supports context.
 *	@category		Library
 *	@package		CeusMedia_Cache_Adapter
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class Folder extends AbstractAdapter implements SimpleCacheInterface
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
	 *	@param		string			$resource		Path name of folder for cache files, e.g. 'cache/'
	 *	@param		string|NULL		$context		Internal prefix for keys for separation
	 *	@param		integer|NULL	$expiration		Data lifetime in seconds or expiration timestamp
	 *	@return		void
	 */
	public function __construct( $resource, ?string $context = NULL, ?int $expiration = NULL )
	{
		$resource	= preg_replace( "@(.+)/$@", "\\1", $resource )."/";
		if( !file_exists( $resource ) )
			FolderEditor::createFolder( $resource );
		$this->path		= $resource;
		if( $context !== NULL )
			$this->setContext( $context );
		if( $expiration !== NULL )
			$this->setExpiration( $expiration );
	}

	/**
	 *	Removes all expired or invalid cache files of current context.
	 *	@access		public
	 *	@param		integer		$expires		Optional: also remove files older than this number of seconds
	 *	@return		integer		Number of removed files
	 *	@throws		SimpleCacheException	if a cache file is not readable
	 *	@codeCoverageIgnore
	 */
	public function cleanUp( int $expires = 0 ): int
	{
		$number	= 0;
		$edge	= time() - abs( $expires );
		$index	= new RecursiveFolderIterator( $this->getFolder(), TRUE, FALSE, FALSE );
		foreach( $index as $entry ){
			$pathName	= $entry->getPathname();
			clearstatcache( TRUE, $pathName );
			if( 0 !== $expires && filemtime( $pathName ) <= $edge ){
				$number	+= (int) @unlink( $pathName );
				continue;
			}
			$fileExists	= file_exists( $pathName );
			[$isHit]	= $this->readEntry( $pathName );
			if( !$isHit && $fileExists && !file_exists( $pathName ) )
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
		$folder	= $this->getFolder();
		if( !is_dir( $folder ) )
			return TRUE;
		$withSubFolders	= NULL === $this->context;									//  without context: also all context folders
		foreach( new DirectoryIterator( $folder ) as $entry ){
			if( $entry->isDot() || $this->isTemporaryFile( $entry->getFilename() ) )		//  keep files being written by others
				continue;
			if( $entry->isDir() ){
				if( $withSubFolders )
					$this->recursiveRemoveDirectory( $entry->getPathname() );
			}
			else
				@unlink( $entry->getPathname() );
		}
		return TRUE;
	}

	/**
	 *	Delete an item from the cache by its unique key.
	 *
	 *	@access		public
	 *	@param		string		$key		The unique cache key of the item to delete.
	 *	@return		boolean		True if the item was successfully removed (or was not existing). False if there was an error.
	 *	@throws		SimpleCacheInvalidArgumentException		if the $key string is not a legal value
	 *	@throws		SimpleCacheException					if file is not writable
	 */
	public function delete( string $key ): bool
	{
		$this->checkKey( $key );
		$uri	= $this->getFolder().$key;
		if( !file_exists( $uri ) )
			return TRUE;
		try{
			return FileEditor::delete( $uri );
		}
		catch( IoException $e ){
			throw new SimpleCacheException( 'Deleting data failed', 0, $e );
		}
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
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value.
	 *	@throws		SimpleCacheException				if file is not readable
	 */
	public function get( string $key, mixed $default = NULL ): mixed
	{
		$this->checkKey( $key );
		[$isHit, $value]	= $this->readEntry( $this->getFolder().$key );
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
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value.
	 */
	public function has( string $key ): bool
	{
		$this->checkKey( $key );
		[$isHit]	= $this->readEntry( $this->getFolder().$key );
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
		foreach( new DirectoryIterator( $this->getFolder() ) as $entry ){
			if( $entry->isDot() || !$entry->isFile() )										//  skip context folders
				continue;
			$key	= $entry->getFilename();
			if( 1 !== preg_match( $this->regexKey, $key ) )									//  skip temporary and foreign files
				continue;
			[$isHit]	= $this->readEntry( $entry->getPathname() );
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
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value.
	 *	@throws		SimpleCacheException				if file is not writable
	 */
	public function set( string $key, mixed $value, DateInterval|int|null $ttl = NULL ): bool
	{
		$this->checkKey( $key );
		if( is_resource( $value ) )
			throw new SimpleCacheInvalidArgumentException( 'Value must not be a resource' );
		$uri		= $this->getFolder().$key;
		$expiresAt	= $this->getExpiresAt( $ttl );
		if( $this->isExpiredAt( $expiresAt ) ){
			@unlink( $uri );
			return TRUE;
		}
		try{
			if( !is_dir( $this->getFolder() ) )												//  may have been removed by clear() of another instance
				@mkdir( $this->getFolder(), 0777, TRUE );
			AtomicFile::write( $uri, $this->encodeValue( $this->wrapValue( $value, $expiresAt ) ) );
		}
		catch( RuntimeException $e ){
			throw new SimpleCacheException( $e->getMessage(), 0, $e );
		}
		return TRUE;
	}

	/**
	 *	Sets context folder within storage.
	 *	If folder is not existing, it will be created.
	 *	@access		public
	 *	@param		string|NULL		$context		Context folder within storage
	 *	@return		static
	 *	@throws		SimpleCacheInvalidArgumentException	if context would lead outside of storage folder
	 */
	public function setContext( ?string $context = NULL ): static
	{
		if( NULL === $context || 0 === strlen( trim( $context ) ) ){
			$this->context	= NULL;
		}
		else {
			if( !$this->isSafePath( $context ) )
				throw new SimpleCacheInvalidArgumentException( 'Invalid context (path traversal): '.$context );
			$this->context = preg_replace( "@(.+)/$@", "\\1", $context )."/";
			if( !file_exists( $this->getFolder() ) )
				FolderEditor::createFolder( $this->getFolder() );
		}
		return $this;
	}

	//  --  PROTECTED  --  //

	/**
	 *	Returns path of folder of current context.
	 *	Each segment of a context folder is prefixed by "@", which is not allowed in keys,
	 *	so key files and context folders cannot collide.
	 *	@access		protected
	 *	@return		string
	 */
	protected function getFolder(): string
	{
		if( NULL === $this->context )
			return $this->path;
		$segments	= explode( '/', trim( $this->context, '/' ) );
		return $this->path.join( '/', array_map( static fn( string $segment ): string => '@'.$segment, $segments ) ).'/';
	}

	/**
	 *	Indicates whether a file name belongs to a temporary file of AtomicFile, which is being written.
	 *	@access		protected
	 *	@param		string		$fileName
	 *	@return		bool
	 */
	protected function isTemporaryFile( string $fileName ): bool
	{
		return str_contains( $fileName, '~' ) && str_ends_with( $fileName, '.tmp' );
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
		catch( IoException $e ){
			throw new SimpleCacheException( $e->getMessage(), 0, $e );
		}
		$envelope	= $this->decodeValueOrNull( $content );
		$entry	= $this->unwrapValue( $envelope );
		if( !$entry[0] && $this->isEnvelope( $envelope ) )
			@unlink( $uri );
		return $entry;
	}

	/**
	 *	Removes folder and its files recursively (rrmdir).
	 *	@access		protected
	 *	@param		string		$folder		Path name of folder to remove
	 *	@return		void
	 *	@codeCoverageIgnore
	 */
	protected function recursiveRemoveDirectory(string $folder ): void
	{
		$index	= new DirectoryIterator( $folder );
		foreach( $index as $entry ){
			if( $entry->isDot() )
				continue;
			if( $entry->isDir() )
				$this->recursiveRemoveDirectory( $entry->getPathname() );
			else
				@unlink( $entry->getPathname() );
		}
		unset( $entry );
		unset( $index );
		rmdir( $folder );
	}
}
