<?php
declare(strict_types=1);

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_CachePool
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\CachePool;

use Psr\Cache\CacheException as CacheExceptionInterface;
use Exception as BaseException;

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_CachePool
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class Exception extends BaseException implements CacheExceptionInterface
{
}
