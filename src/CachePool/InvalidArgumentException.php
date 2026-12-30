<?php
declare(strict_types=1);

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_CachePool
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\CachePool;

use Psr\Cache\InvalidArgumentException as InvalidArgumentExceptionInterface;

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_CachePool
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class InvalidArgumentException extends Exception implements InvalidArgumentExceptionInterface
{
}
