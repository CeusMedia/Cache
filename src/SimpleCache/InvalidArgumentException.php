<?php
declare(strict_types=1);

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_SimpleCache
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\SimpleCache;

use Psr\SimpleCache\InvalidArgumentException as InvalidArgumentExceptionInterface;

/**
 *	....
 *	@category		Library
 *	@package		CeusMedia_Cache_SimpleCache
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class InvalidArgumentException extends Exception implements InvalidArgumentExceptionInterface
{
}
