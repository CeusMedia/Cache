<?php
declare(strict_types=1);

/**
 *	Aliases for classes, which have been moved into sub namespaces.
 *	Loaded by composer (autoload.files), so old class names keep working, also in catch blocks.
 *	@category		Library
 *	@package		CeusMedia_Cache
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@deprecated		use new class names instead, these aliases will be removed in a future version
 */

$aliases	= [
	\CeusMedia\Cache\CachePool\Exception::class						=> 'CeusMedia\\Cache\\CachePoolException',
	\CeusMedia\Cache\CachePool\Factory::class						=> 'CeusMedia\\Cache\\CachePoolFactory',
	\CeusMedia\Cache\CachePool\InvalidArgumentException::class		=> 'CeusMedia\\Cache\\CachePoolInvalidArgumentException',
	\CeusMedia\Cache\CachePool\Item::class							=> 'CeusMedia\\Cache\\CachePoolItem',
	\CeusMedia\Cache\SimpleCache\Exception::class					=> 'CeusMedia\\Cache\\SimpleCacheException',
	\CeusMedia\Cache\SimpleCache\Factory::class						=> 'CeusMedia\\Cache\\SimpleCacheFactory',
	\CeusMedia\Cache\SimpleCache\InvalidArgumentException::class	=> 'CeusMedia\\Cache\\SimpleCacheInvalidArgumentException',
];
foreach( $aliases as $className => $alias )
	if( !class_exists( $alias, FALSE ) )
		class_alias( $className, $alias );
unset( $aliases, $className, $alias );
