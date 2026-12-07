<?php
declare(strict_types=1);

/**
 *	PSR-6 cache pool, using a PSR-16 adapter as storage.
 *	@category		Library
 *	@package		CeusMedia_Cache
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache;

use CeusMedia\Cache\CachePool\Exception as CachePoolException;
use CeusMedia\Cache\CachePool\InvalidArgumentException;
use CeusMedia\Cache\CachePool\Item;
use DateTimeImmutable;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\SimpleCache\CacheException as SimpleCacheExceptionInterface;
use Psr\SimpleCache\InvalidArgumentException as SimpleCacheInvalidArgumentExceptionInterface;
use stdClass;
use Throwable;

/**
 *	PSR-6 cache pool, using a PSR-16 adapter as storage.
 *	Deferred items are kept in memory until commit() is called or the pool is destructed.
 *	@category		Library
 *	@package		CeusMedia_Cache
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class CachePool implements CacheItemPoolInterface
{
	/**	@var		SimpleCacheInterface		$adapter */
	protected SimpleCacheInterface $adapter;

	/**	@var		array<int|string,array{0: mixed, 1: int|NULL}>	$deferred	Map of keys and pairs of value and expiration timestamp */
	protected array $deferred		= [];

	public function __construct( SimpleCacheInterface $adapter )
	{
		$this->adapter	= $adapter;
	}

	/**
	 *	Persists deferred items.
	 */
	public function __destruct()
	{
		try{
			$this->commit();
		}
		catch( Throwable ){
		}
	}

	/**
	 *	Deletes all items in the pool, including deferred items.
	 *
	 *	@return		bool		True if the pool was successfully cleared. False if there was an error.
	 */
	public function clear(): bool
	{
		$this->deferred	= [];
		try{
			return $this->call( fn() => $this->adapter->clear() );
		}
		catch( CachePoolException ){
			return FALSE;
		}
	}

	/**
	 *	Persists any deferred cache items.
	 *
	 *	@return		bool		True if all not-yet-saved items were successfully saved or there were none. False otherwise.
	 */
	public function commit(): bool
	{
		$result	= TRUE;
		foreach( $this->deferred as $key => [$value, $expiresAt] ){
			$result	= $this->persist( (string) $key, $value, $expiresAt ) && $result;
			unset( $this->deferred[$key] );
		}
		return $result;
	}

	/**
	 *	Removes the item from the pool.
	 *
	 *	@param		string		$key		The key to delete.
	 *	@return		bool		True if the item was successfully removed (or did not exist). False if there was an error.
	 *	@throws		InvalidArgumentException	if the $key string is not a legal value
	 */
	public function deleteItem( string $key ): bool
	{
		unset( $this->deferred[$key] );
		try{
			$this->call( fn() => $this->adapter->delete( $key ) );
			return TRUE;
		}
		catch( InvalidArgumentException $e ){
			throw $e;
		}
		catch( CachePoolException ){
			return FALSE;
		}
	}

	/**
	 *	Removes multiple items from the pool.
	 *
	 *	@param		string[]		$keys		An array of keys that should be removed from the pool.
	 *	@return		bool		True if the items were successfully removed. False if there was an error.
	 *	@throws		InvalidArgumentException	if any of the keys in $keys are not a legal value
	 */
	public function deleteItems( array $keys ): bool
	{
		foreach( $keys as $key )
			$this->validateKey( $key );
		$result	= TRUE;
		foreach( $keys as $key )
			$result	= $this->deleteItem( $key ) && $result;
		return $result;
	}

	/**
	 *	Returns a Cache Item representing the specified key.
	 *	This method always returns a CacheItemInterface object, even in case of a cache miss.
	 *
	 *	@param		string		$key		The key for which to return the corresponding Cache Item.
	 *	@return		Item			The corresponding Cache Item.
	 *	@throws		InvalidArgumentException	if the $key string is not a legal value
	 *	@throws		CachePoolException			if reading from storage failed
	 */
	public function getItem( string $key ): Item
	{
		if( array_key_exists( $key, $this->deferred ) ){
			[$value, $expiresAt]	= $this->deferred[$key];
			if( NULL !== $expiresAt && $expiresAt <= time() )
				return new Item( $key );
			$item	= new Item( $key, $value, TRUE );
			if( NULL !== $expiresAt )
				$item->expiresAt( new DateTimeImmutable( '@'.$expiresAt ) );
			return $item;
		}

		$miss	= new stdClass();
		$value	= $this->call( fn() => $this->adapter->get( $key, $miss ) );
		if( $value === $miss )
			return new Item( $key );
		return new Item( $key, $value, TRUE );
	}

	/**
	 *	Returns a traversable set of cache items.
	 *
	 *	@param		string[]		$keys		An indexed array of keys of items to retrieve.
	 *	@return		array<string,Item>	Cache items keyed by the cache keys, also for keys not found.
	 *	@throws		InvalidArgumentException	if any of the keys in $keys are not a legal value
	 *	@throws		CachePoolException			if reading from storage failed
	 */
	public function getItems( array $keys = [] ): iterable
	{
		foreach( $keys as $key )
			$this->validateKey( $key );
		$items	= [];
		foreach( $keys as $key )
			$items[$key]	= $this->getItem( $key );
		return $items;
	}

	/**
	 *	Confirms if the cache contains specified cache item.
	 *
	 *	@param		string		$key		The key for which to check existence.
	 *	@return		bool		True if item exists in the cache, false otherwise.
	 *	@throws		InvalidArgumentException	if the $key string is not a legal value
	 *	@throws		CachePoolException			if reading from storage failed
	 */
	public function hasItem( string $key ): bool
	{
		if( array_key_exists( $key, $this->deferred ) ){
			$expiresAt	= $this->deferred[$key][1];
			return NULL === $expiresAt || $expiresAt > time();
		}
		return $this->call( fn() => $this->adapter->has( $key ) );
	}

	/**
	 *	Persists a cache item immediately.
	 *
	 *	@param		CacheItemInterface		$item		The cache item to save.
	 *	@return		bool		True if the item was successfully persisted. False if there was an error.
	 */
	public function save( CacheItemInterface $item ): bool
	{
		unset( $this->deferred[$item->getKey()] );
		[$value, $expiresAt]	= $this->extractItem( $item );
		return $this->persist( $item->getKey(), $value, $expiresAt );
	}

	/**
	 *	Sets a cache item to be persisted later.
	 *
	 *	@param		CacheItemInterface		$item		The cache item to save.
	 *	@return		bool		False if the item could not be queued or if a commit was attempted and failed. True otherwise.
	 */
	public function saveDeferred( CacheItemInterface $item ): bool
	{
		$this->deferred[$item->getKey()]	= $this->extractItem( $item );
		return TRUE;
	}

	//  --  PROTECTED  --  //

	/**
	 *	Calls adapter and converts PSR-16 exceptions to PSR-6 exceptions.
	 *	@access		protected
	 *	@template	T
	 *	@param		callable(): T	$callback
	 *	@return		T
	 *	@throws		InvalidArgumentException	if a key is invalid
	 *	@throws		CachePoolException			if adapter failed
	 */
	protected function call( callable $callback ): mixed
	{
		try{
			return $callback();
		}
		catch( SimpleCacheInvalidArgumentExceptionInterface $e ){
			throw new InvalidArgumentException( $e->getMessage(), 0, $e );
		}
		catch( SimpleCacheExceptionInterface $e ){
			throw new CachePoolException( $e->getMessage(), 0, $e );
		}
	}

	/**
	 *	Returns value and expiration timestamp of item.
	 *	@access		protected
	 *	@param		CacheItemInterface		$item
	 *	@return		array{0: mixed, 1: int|NULL}
	 */
	protected function extractItem( CacheItemInterface $item ): array
	{
		if( $item instanceof Item )
			return [$item->getValueToSave(), $item->getExpiresAt()];
		return [$item->get(), NULL];
	}

	/**
	 *	Writes value to adapter. Already expired items are deleted instead.
	 *	@access		protected
	 *	@param		string		$key
	 *	@param		mixed		$value
	 *	@param		int|NULL	$expiresAt		Expiration timestamp, NULL for default of adapter
	 *	@return		bool
	 */
	protected function persist( string $key, mixed $value, ?int $expiresAt ): bool
	{
		try{
			if( NULL === $expiresAt )
				return $this->call( fn() => $this->adapter->set( $key, $value ) );
			$ttl	= $expiresAt - time();
			if( $ttl <= 0 ){
				$this->call( fn() => $this->adapter->delete( $key ) );
				return TRUE;
			}
			return $this->call( fn() => $this->adapter->set( $key, $value, $ttl ) );
		}
		catch( CachePoolException ){
			return FALSE;
		}
	}

	/**
	 *	Validates key by asking the adapter.
	 *	@access		protected
	 *	@param		mixed		$key
	 *	@return		void
	 *	@throws		InvalidArgumentException	if the key is not a legal value
	 */
	protected function validateKey( mixed $key ): void
	{
		if( !is_string( $key ) )
			throw new InvalidArgumentException( 'Invalid key type: '.get_debug_type( $key ) );
		if( array_key_exists( $key, $this->deferred ) )
			return;
		$this->call( fn() => $this->adapter->has( $key ) );
	}
}
