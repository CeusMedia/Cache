<?php
declare(strict_types=1);

namespace CeusMedia\CacheTest\Unit\Adapter;

use CeusMedia\Cache\Adapter\Memcache as MemcacheAdapter;
use CeusMedia\CacheTest\TestCase;
use ReflectionClass;
use ReflectionMethod;

class MemcacheTest extends TestCase
{
	public function test_getMemcacheExpiration(): void
	{
		if( !class_exists( 'Memcache', FALSE ) )
			self::markTestSkipped( 'Memcache extension not available' );

		//  no server connection needed, so skip constructor
		$adapter	= ( new ReflectionClass( MemcacheAdapter::class ) )->newInstanceWithoutConstructor();
		$method		= new ReflectionMethod( $adapter, 'getMemcacheExpiration' );
		self::assertSame( 0, $method->invoke( $adapter, 0 ) );
		self::assertSame( 60, $method->invoke( $adapter, 60 ), 'Relative seconds up to 30 days' );
		self::assertSame( 30 * 86400, $method->invoke( $adapter, 30 * 86400 ) );
		self::assertEqualsWithDelta( time() + 40 * 86400, $method->invoke( $adapter, 40 * 86400 ), 2, 'Timestamp above 30 days' );
	}
}
