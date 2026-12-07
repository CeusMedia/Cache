<?php
declare(strict_types=1);

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_SimpleCache
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\SimpleCache;

use Psr\SimpleCache\CacheException as CacheExceptionInterface;
use Exception as BaseException;

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_SimpleCache
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class Exception extends BaseException implements CacheExceptionInterface
{
}
