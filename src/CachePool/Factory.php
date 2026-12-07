<?php
declare(strict_types=1);

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_CachePool
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\CachePool;

use CeusMedia\Cache\CachePool;
use CeusMedia\Cache\SimpleCache\Factory as SimpleCacheFactory;

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_CachePool
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class Factory
{
	/**
	 *	...
	 *
	 *	@access		public
	 *	@static
	 *	@param		string		$adapterType		...
	 *	@param		mixed		$adapterResource	...
	 *	@return		CachePool
	 */
	public static function createPool( string $adapterType, $adapterResource ): CachePool
	{
		$adapter	= SimpleCacheFactory::createStorage( $adapterType, $adapterResource );
		return new CachePool( $adapter );
	}
}
