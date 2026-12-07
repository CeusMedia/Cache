<?php
declare(strict_types=1);

namespace CeusMedia\CacheTest\Integration;

use CeusMedia\Cache\Adapter\Memory;
use CeusMedia\Cache\CachePool;
use CeusMedia\Cache\CachePool\Item as CachePoolItem;
use CeusMedia\CacheTest\TestCase;
use DateInterval;
use DateTimeImmutable;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException;

class CachePoolTest extends TestCase
{
	protected Memory $adapter;

	protected CachePool $pool;

	public function test_implementsPsr6(): void
	{
		self::assertInstanceOf( CacheItemPoolInterface::class, $this->pool );
	}

	public function test_getItem_missAndHit(): void
	{
		$item	= $this->pool->getItem( 'key1' );
		self::assertSame( 'key1', $item->getKey() );
		self::assertFalse( $item->isHit() );
		self::assertNull( $item->get() );

		$item->set( 'value1' );
		self::assertNull( $item->get(), 'Value of miss must be NULL until saved' );
		self::assertTrue( $this->pool->save( $item ) );

		$item	= $this->pool->getItem( 'key1' );
		self::assertTrue( $item->isHit() );
		self::assertSame( 'value1', $item->get() );
		self::assertTrue( $this->pool->hasItem( 'key1' ) );
	}

	public function test_getItem_nullValueIsHit(): void
	{
		$this->pool->save( $this->pool->getItem( 'key1' )->set( NULL ) );
		$item	= $this->pool->getItem( 'key1' );
		self::assertTrue( $item->isHit() );
		self::assertNull( $item->get() );
	}

	public function test_getItem_withInvalidKey(): void
	{
		$this->expectException( InvalidArgumentException::class );
		$this->pool->getItem( 'invalid{key}' );
	}

	public function test_getItems(): void
	{
		self::assertSame( [], $this->pool->getItems() );
		$this->pool->save( $this->pool->getItem( 'key1' )->set( 'value1' ) );
		$items	= $this->pool->getItems( ['key1', 'key2'] );
		self::assertSame( ['key1', 'key2'], array_keys( $items ) );
		self::assertInstanceOf( CachePoolItem::class, $items['key1'] );
		self::assertTrue( $items['key1']->isHit() );
		self::assertSame( 'value1', $items['key1']->get() );
		self::assertFalse( $items['key2']->isHit() );
	}

	public function test_getItems_withInvalidKey(): void
	{
		$this->expectException( InvalidArgumentException::class );
		$this->pool->getItems( ['valid', 'in:valid'] );
	}

	public function test_expiresAfter(): void
	{
		$this->pool->save( $this->pool->getItem( 'key1' )->set( 'a' )->expiresAfter( 60 ) );
		$this->pool->save( $this->pool->getItem( 'key2' )->set( 'b' )->expiresAfter( new DateInterval( 'PT1M' ) ) );
		$this->pool->save( $this->pool->getItem( 'key3' )->set( 'c' )->expiresAfter( -1 ) );
		$this->pool->save( $this->pool->getItem( 'key4' )->set( 'd' )->expiresAfter( 1 ) );
		self::assertTrue( $this->pool->hasItem( 'key1' ) );
		self::assertTrue( $this->pool->hasItem( 'key2' ) );
		self::assertFalse( $this->pool->hasItem( 'key3' ) );
		sleep( 2 );
		self::assertFalse( $this->pool->getItem( 'key4' )->isHit() );
	}

	public function test_expiresAt(): void
	{
		$this->pool->save( $this->pool->getItem( 'key1' )->set( 'a' )->expiresAt( new DateTimeImmutable( '+1 hour' ) ) );
		$this->pool->save( $this->pool->getItem( 'key2' )->set( 'b' )->expiresAt( new DateTimeImmutable( '-1 hour' ) ) );
		$this->pool->save( $this->pool->getItem( 'key3' )->set( 'c' )->expiresAt( NULL ) );
		self::assertTrue( $this->pool->hasItem( 'key1' ) );
		self::assertFalse( $this->pool->hasItem( 'key2' ) );
		self::assertTrue( $this->pool->hasItem( 'key3' ) );
	}

	public function test_deferred(): void
	{
		$item	= $this->pool->getItem( 'key1' )->set( 'value1' );
		self::assertTrue( $this->pool->saveDeferred( $item ) );
		self::assertFalse( $this->adapter->has( 'key1' ), 'Deferred item must not be persisted yet' );
		self::assertTrue( $this->pool->hasItem( 'key1' ) );
		self::assertSame( 'value1', $this->pool->getItem( 'key1' )->get() );

		self::assertTrue( $this->pool->commit() );
		self::assertSame( 'value1', $this->adapter->get( 'key1' ) );
	}

	public function test_deferred_committedOnDestruct(): void
	{
		$pool	= new CachePool( $this->adapter );
		$pool->saveDeferred( $pool->getItem( 'key1' )->set( 'value1' ) );
		unset( $pool );
		self::assertSame( 'value1', $this->adapter->get( 'key1' ) );
	}

	public function test_deferred_removedByDeleteAndClear(): void
	{
		$this->pool->saveDeferred( $this->pool->getItem( 'key1' )->set( 'value1' ) );
		self::assertTrue( $this->pool->deleteItem( 'key1' ) );
		self::assertFalse( $this->pool->hasItem( 'key1' ) );

		$this->pool->saveDeferred( $this->pool->getItem( 'key2' )->set( 'value2' ) );
		self::assertTrue( $this->pool->clear() );
		self::assertTrue( $this->pool->commit() );
		self::assertFalse( $this->adapter->has( 'key2' ) );
	}

	public function test_deleteItems(): void
	{
		$this->pool->save( $this->pool->getItem( 'key1' )->set( 'value1' ) );
		$this->pool->save( $this->pool->getItem( 'key2' )->set( 'value2' ) );
		self::assertTrue( $this->pool->deleteItem( 'notExisting' ) );
		self::assertTrue( $this->pool->deleteItems( ['key1', 'key2'] ) );
		self::assertFalse( $this->pool->hasItem( 'key1' ) );
		self::assertFalse( $this->pool->hasItem( 'key2' ) );
	}

	public function test_deleteItems_withInvalidKey(): void
	{
		$this->pool->save( $this->pool->getItem( 'key1' )->set( 'value1' ) );
		try{
			$this->pool->deleteItems( ['key1', 'in/valid'] );
			self::fail( 'Exception expected' );
		}
		catch( InvalidArgumentException ){
			self::assertTrue( $this->pool->hasItem( 'key1' ), 'Nothing must be deleted, if any key is invalid' );
		}
	}

	protected function setUp(): void
	{
		$this->adapter	= new Memory( NULL );
		$this->pool		= new CachePool( $this->adapter );
	}
}
