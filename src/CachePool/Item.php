<?php
declare(strict_types=1);

/**
 *	Cache item of PSR-6 cache pool.
 *	@category		Library
 *	@package		CeusMedia_Cache_CachePool
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\CachePool;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Psr\Cache\CacheItemInterface;

/**
 *	Cache item of PSR-6 cache pool.
 *	Items are created by the pool, which loads the value from the adapter.
 *	@category		Library
 *	@package		CeusMedia_Cache_CachePool
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class Item implements CacheItemInterface
{
	/**	@var		string						$key */
	protected string $key;

	/**	@var		mixed						$value */
	protected mixed $value						= NULL;

	/**	@var		boolean						$isHit */
	protected bool $isHit						= FALSE;

	/**	@var		int|NULL					$expiresAt		Expiration timestamp, NULL for default of pool */
	protected ?int $expiresAt					= NULL;

	/**
	 *	Constructor.
	 *
	 *	@access		public
	 *	@param		string		$key			Key of cache item
	 *	@param		mixed		$value			Value loaded from cache, if hit
	 *	@param		bool		$isHit			Flag: item has been found in cache
	 *	@return		void
	 */
	public function __construct( string $key, mixed $value = NULL, bool $isHit = FALSE )
	{
		$this->key		= $key;
		$this->isHit	= $isHit;
		$this->value	= $isHit ? $value : NULL;
	}

	/**
	 *	Returns the key for the current cache item.
	 *
	 *	@access		public
	 *	@return		string		The key string for this cache item.
	 */
	public function getKey(): string
	{
		return $this->key;
	}

	/**
	 *	Retrieves the value of the item from the cache associated with this object's key.
	 *	If isHit() returns false, this method returns null.
	 *
	 *	@access		public
	 *	@return		mixed		The value corresponding to this cache item's key, or null if not found.
	 */
	public function get(): mixed
	{
		return $this->isHit ? $this->value : NULL;
	}

	/**
	 *	Returns value to persist, even if item is not a hit (in contrast to get()).
	 *	@access		public
	 *	@internal	used by pool to save items
	 *	@return		mixed
	 */
	public function getValueToSave(): mixed
	{
		return $this->value;
	}

	/**
	 *	Returns expiration timestamp set by expiresAt or expiresAfter.
	 *	NULL means that the default expiration of the pool is to be used.
	 *
	 *	@access		public
	 *	@return		int|NULL
	 */
	public function getExpiresAt(): ?int
	{
		return $this->expiresAt;
	}

	/**
	 *	Confirms if the cache item lookup resulted in a cache hit.
	 *
	 *	@access		public
	 *	@return		bool		True if the request resulted in a cache hit. False otherwise.
	 */
	public function isHit(): bool
	{
		return $this->isHit;
	}

	/**
	 *	Sets the value represented by this cache item.
	 *	The item will not be persisted until it is saved by the pool.
	 *
	 *	@access		public
	 *	@param		mixed		$value		The serializable value to be stored.
	 *	@return		static		The invoked object.
	 */
	public function set( mixed $value ): static
	{
		$this->value	= $value;
		return $this;
	}

	/**
	 *	Sets the expiration time for this cache item.
	 *
	 *	@access		public
	 *	@param		int|DateInterval|NULL		$time
	 *		The period of time from the present after which the item MUST be considered expired.
	 *		An integer parameter is understood to be the time in seconds until expiration.
	 *		If null is passed, the default expiration of the pool is used.
	 *	@return		static		The called object.
	 */
	public function expiresAfter( DateInterval|int|null $time ): static
	{
		if( NULL === $time )
			$this->expiresAt	= NULL;
		else if( $time instanceof DateInterval )
			$this->expiresAt	= ( new DateTimeImmutable() )->add( $time )->getTimestamp();
		else
			$this->expiresAt	= time() + $time;
		return $this;
	}

	/**
	 *	Sets the expiration time for this cache item.
	 *
	 *	@access		public
	 *	@param		DateTimeInterface|NULL		$expiration
	 *		The point in time after which the item MUST be considered expired.
	 *		If null is passed, the default expiration of the pool is used.
	 *	@return		static		The called object.
	 */
	public function expiresAt( ?DateTimeInterface $expiration ): static
	{
		$this->expiresAt	= $expiration?->getTimestamp();
		return $this;
	}
}
