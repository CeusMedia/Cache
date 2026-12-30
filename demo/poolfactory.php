<?php
declare(strict_types=1);

( @include __DIR__.'/../vendor/autoload.php' ) or die( 'Please use composer to install required packages.' . PHP_EOL );

use CeusMedia\Cache\CachePool\Factory as CachePoolFactory;

$pool	= CachePoolFactory::createPool( 'IniFile', __DIR__.'/caches/pool.ini' );
$item	= $pool->getItem( 'datetime' );

if( !$item->isHit() ){
	$item->set( date( DATE_ATOM ) );
	$pool->save( $item );
	$item	= $pool->getItem( 'datetime' );					//  item of a miss returns NULL, even after set (PSR-6)
} else {
	print 'Value is in cache'.PHP_EOL;
}
//print_r( $item );

print 'Value currently: '.$item->get().PHP_EOL;
