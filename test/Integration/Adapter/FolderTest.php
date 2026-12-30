<?php
/** @noinspection PhpMultipleClassDeclarationsInspection */

namespace CeusMedia\CacheTest\Integration\Adapter;

use CeusMedia\Cache\Adapter\Folder as FolderAdapter;
use CeusMedia\Cache\SimpleCache\InvalidArgumentException as SimpleCacheInvalidArgumentException;

class FolderTest extends AdapterTestCase
{
	protected string $path;

	public function test_construct(): void
	{
		$adapter = new FolderAdapter( $this->path, 'context', 120 );
		self::assertEquals( 'context/', $adapter->getContext() );
		self::assertEquals( 120, $adapter->getExpiration() );
	}

	/** @noinspection PhpUnhandledExceptionInspection */
	public function test_clear(): void
	{
		$this->adapter->setMultiple( ['key1' => 'value1'] );
		self::assertTrue( $this->adapter->clear() );
		self::assertEquals( [], $this->adapter->index() );
		self::assertTrue( $this->adapter->clear() );

		$this->adapter->setContext( 'a' );
		$this->adapter->setMultiple( ['key3' => 'value3', 'key4' => 'value4'] );
		self::assertTrue( $this->adapter->clear() );
		self::assertEquals( [], $this->adapter->index() );
	}

	public function test_delete(): void
	{
		parent::testDelete();
	}

	public function test_delete_byMagic(): void
	{
		parent::testDeleteByMagic();
	}

	public function test_delete_byOffset(): void
	{
		parent::testDeleteByOffset();
	}

	public function test_delete_withException1(): void
	{
		parent::testDeleteWithExceptionInvalidKey();
	}

/*	public function test_delete_withException2(): void
	{
		$this->expectException( SimpleCacheException::class );
		$this->adapter->delete( 'not_existing' );
	}*/

	public function test_deleteMultiple(): void
	{
		parent::testDeleteMultiple();
	}

	/** @noinspection PhpUnhandledExceptionInspection */
	public function test_get(): void
	{
//		self::assertNull( $this->adapter->get( 'key1' ) );

		$this->adapter->setMultiple( ['key1' => 'value1'] );
		self::assertEquals( 'value1', $this->adapter->get( 'key1' ) );

		$this->adapter->setMultiple( ['key1' => 'value1', 'key2' => 'value2'] );
		self::assertEquals( 'value1', $this->adapter->get( 'key1' ) );
		self::assertEquals( 'value2', $this->adapter->get( 'key2' ) );

		self::assertNull( $this->adapter->get( 'notExistingKey' ) );

		$this->adapter->setContext( 'ctx1' );
		$this->adapter->setMultiple( ['key3' => 'value3', 'key4' => 'value4'] );
		self::assertEquals( 'value3', $this->adapter->get( 'key3' ) );
		self::assertEquals( 'value4', $this->adapter->get( 'key4' ) );

		self::assertNull( $this->adapter->get( 'notExistingKey' ) );
	}

	public function test_get_byMagic(): void
	{
		parent::testGetByMagic();
	}

	public function test_get_byOffset(): void
	{
		parent::testGetByOffset();
	}

	public function test_get_withDefault(): void
	{
		parent::testGetWithDefault();
	}

	public function test_get_withException1(): void
	{
		parent::testGetWithExceptionInvalidKey();
	}

	/** @noinspection PhpUnhandledExceptionInspection */
	public function test_getMultiple(): void
	{
		self::assertEquals( [], $this->adapter->index() );

		$data1	= ['key1' => 'value1', 'key2' => 'value2'];
		$this->adapter->setMultiple( $data1 );

		self::assertTrue( $this->adapter->setMultiple( $data1 ) );
		self::assertEqualsCanonicalizing( array_keys( $data1 ), $this->adapter->index() );
		self::assertEquals( $data1, $this->adapter->getMultiple( array_keys( $data1 ) ) );

		$this->adapter->setContext( 'key' );

		$data2	= ['key3' => 'value3', 'key4' => 'value4'];
		$this->adapter->setMultiple( $data2 );

		self::assertTrue( $this->adapter->setMultiple( $data2 ) );
		self::assertEqualsCanonicalizing( array_keys( $data2 ), $this->adapter->index() );
		self::assertEquals( $data2, $this->adapter->getMultiple( array_keys( $data2 ) ) );
	}

	public function test_has(): void
	{
		parent::testHas();
	}

	public function test_has_byMagic(): void
	{
		parent::testHasByMagic();
	}

	public function test_has_byOffset(): void
	{
		parent::testHasByOffset();
	}

	public function test_index(): void
	{
		parent::testIndex();
	}

	/** @noinspection PhpUnhandledExceptionInspection */
	public function test_set(): void
	{
//		self::assertNull( $this->adapter->get( 'key1' ) );

		$this->adapter->set( 'key1', 'value1' );
		self::assertEquals( 'value1', $this->adapter->get( 'key1' ) );

		$this->adapter->set( 'key2', 'value2' );
		self::assertEquals( 'value2', $this->adapter->get( 'key2' ) );
		self::assertEqualsCanonicalizing( ['key1', 'key2'], $this->adapter->index() );

		$this->adapter->setContext( 'key' );

		$this->adapter->set( 'key3', 'value3' );

		self::assertEquals( 'value3', $this->adapter->get( 'key3' ) );
		self::assertNull( $this->adapter->get( 'key2' ) );
		self::assertEquals( ['key3'], $this->adapter->index() );
	}

	public function test_setByMagic(): void
	{
		parent::testSetByMagic();
	}

	public function test_setByOffset(): void
	{
		parent::testSetByOffset();
	}

	public function test_set_withException(): void
	{
		parent::testSetWithExceptionInvalidKey();
	}

	public function test_setMultiple(): void
	{
		parent::testSetMultiple();
	}

	public function test_setEncoder(): void
	{
		parent::testSetEncoder();
	}

	public function test_setEncoder_withException(): void
	{
		parent::testSetEncoder_withException();
	}

	public function test_set_withException_reservedCharacters(): void
	{
		foreach( ['sub/key', 'a:b', 'a{b}', 'a(b)', 'a@b', 'a\\b'] as $key ){
			try{
				$this->adapter->set( $key, 'value' );
				self::fail( 'Key "'.$key.'" should be rejected' );
			}
			catch( SimpleCacheInvalidArgumentException ){
				self::assertFalse( file_exists( $this->path.$key ) );
			}
		}
	}

	/**
	 *	@return		array<array<string>>
	 */
	public static function provideTraversalKeys(): array
	{
		return [['..'], ['.'], ['../escaped'], ['../../escaped'], ['a/../../escaped'], ['/absolute'], ['a//b'], ['a/./b'], ['a/..']];
	}

	/**
	 *	@dataProvider	provideTraversalKeys
	 */
	public function test_set_withException_pathTraversal( string $key ): void
	{
		$this->expectException( SimpleCacheInvalidArgumentException::class );
		$this->adapter->set( $key, 'nothing' );
	}

	public function test_setContext_withException_pathTraversal(): void
	{
		$this->expectException( SimpleCacheInvalidArgumentException::class );
		$this->adapter->setContext( '../outside' );
	}

	//  --  PROTECTED  --  //

	/** @noinspection PhpUnhandledExceptionInspection */
	protected function setUp(): void
	{
		$this->path		= $this->pathTests.'data/tmp/adapter/folder/';
		$this->adapter	= new FolderAdapter( $this->path );
//		self::assertInstanceOf( FolderAdapter::class, $object );
//		self::assertTrue( is_dir( $path.'folder' ) );
	}

	protected function tearDown(): void
	{
		$this->adapter->clear();
		$this->adapter->setContext();
		$this->adapter->clear();
	}
}