<?php /** @noinspection PhpMultipleClassDeclarationsInspection */

namespace CeusMedia\CacheTest\Integration\Adapter;

use CeusMedia\Cache\Adapter\Session as SessionAdapter;
use CeusMedia\Cache\SimpleCache\InvalidArgumentException as SimpleCacheInvalidArgumentException;
use CeusMedia\Common\Net\HTTP\PartitionSession;

class SessionTest extends AdapterTestCase
{
	protected string $path;
	protected string $filePath;

	public function test_construct(): void
	{
		$adapter	= new SessionAdapter( 'cli', 'context', 120 );

		$this->adapter->setMultiple( ['key1' => 'value1'] );

		self::assertEquals( 'context', $adapter->getContext() );
		self::assertEquals( 120, $adapter->getExpiration() );
	}

	/** @noinspection PhpUnhandledExceptionInspection */
	public function test_clear_keepsOtherSessionData(): void
	{
		/** @var \CeusMedia\Common\Net\HTTP\PartitionSession $session */
		$session	= ( new \ReflectionProperty( $this->adapter, 'resource' ) )->getValue( $this->adapter );
		$session->set( 'user_id', 42 );
		$session->set( 'flash', 'serialized-looking but foreign: a:1:{' );
		$this->adapter->set( 'key1', 'value1' );
		$this->adapter->setContext( 'ctx' );
		$this->adapter->set( 'key2', 'value2' );
		$this->adapter->setContext( NULL );

		self::assertTrue( $this->adapter->clear() );
		self::assertFalse( $this->adapter->has( 'key1' ) );
		self::assertSame( 42, $session->get( 'user_id' ), 'Other session data must be kept' );
		self::assertSame( 'serialized-looking but foreign: a:1:{', $session->get( 'flash' ) );
		$session->remove( 'user_id' );
		$session->remove( 'flash' );
	}

	public function test_clear(): void
	{
		$this->adapter->setMultiple( ['key1' => 'value1'] );
		self::assertEquals( ['key1'], $this->adapter->index() );
		self::assertTrue( $this->adapter->clear() );
		self::assertEquals( [], $this->adapter->index() );
		self::assertTrue( $this->adapter->clear() );

		$this->adapter->setMultiple( ['a1' => 'value1', 'b1' => 'value2'] );
		self::assertEquals( ['a1', 'b1'], $this->adapter->index() );
		$this->adapter->setContext( 'a' );
		self::assertEquals( [], $this->adapter->index(), 'Contexts are separated' );
		$this->adapter->set( '1', 'value1' );
		$this->adapter->setContext( 'b' );
		$this->adapter->set( '1', 'value2' );
		$this->adapter->setContext( 'a' );
		self::assertTrue( $this->adapter->clear() );
		self::assertEquals( [], $this->adapter->index() );
		$this->adapter->setContext( 'b' );
		self::assertEquals( ['1'], $this->adapter->index() );
		self::assertEquals( 'value2', $this->adapter->get( '1' ) );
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

	public function test_deleteMultiple(): void
	{
		parent::testDeleteMultiple();
	}

	public function test_get(): void
	{
		parent::testGet();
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

		$this->adapter->setMultiple( ['key1' => 'value1'] );
		self::assertEquals( ['key1'], $this->adapter->index() );

		$this->adapter->setMultiple( ['key1' => 'value1', 'key2' => 'value2'] );
		self::assertEquals( ['key1', 'key2'], $this->adapter->index() );

		$this->adapter->setContext( 'key' );
		self::assertEquals( [], $this->adapter->index(), 'Contexts are separated' );
		$this->adapter->setMultiple( ['1' => 'value1', '2' => 'value2'] );
		self::assertEquals( ['1', '2'], $this->adapter->index() );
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

	/** @noinspection PhpUnhandledExceptionInspection */
	public function test_index(): void
	{
		$this->adapter->setMultiple( ['key1' => 'value1', 'key2' => 'value2'] );
		self::assertEquals( ['key1' => 'value1', 'key2' => 'value2'], $this->adapter->getMultiple( ['key1', 'key2'] ) );
		self::assertEquals( ['key1' => 'value1'], $this->adapter->getMultiple( ['key1'] ) );
		self::assertEquals( ['key2' => 'value2'], $this->adapter->getMultiple( ['key2'] ) );

		$this->adapter->setContext( 'key' );
		self::assertEquals( [], $this->adapter->index(), 'Contexts are separated' );
		$this->adapter->setMultiple( ['1' => 'value1', '2' => 'value2'] );
		self::assertEquals( ['1' => 'value1', '2' => 'value2'], $this->adapter->getMultiple( ['1', '2'] ) );
		self::assertEquals( ['1' => 'value1'], $this->adapter->getMultiple( ['1'] ) );
		self::assertEquals( ['2' => 'value2'], $this->adapter->getMultiple( ['2'] ) );
	}

	/** @noinspection PhpUnhandledExceptionInspection */
	public function test_set(): void
	{
//		self::assertNull( $this->adapter->get( 'key1' ) );

		$this->adapter->set( 'key1', 'value1' );
		self::assertEquals( ['key1'], $this->adapter->index() );
		self::assertEquals( 'value1', $this->adapter->get( 'key1' ) );

		$this->adapter->set( 'key2', 'value2' );
		self::assertEquals( ['key1', 'key2'], $this->adapter->index() );
		self::assertEquals( 'value1', $this->adapter->get( 'key1' ) );
		self::assertEquals( 'value2', $this->adapter->get( 'key2' ) );

		$this->adapter->setContext( 'key' );
		self::assertEquals( [], $this->adapter->index(), 'Contexts are separated' );
		$this->adapter->setMultiple( ['1' => 'value1', '2' => 'value2'] );
		$this->adapter->set( '2', 'value2_updated' );
		$this->adapter->set( '3', 'value3' );
		self::assertEquals( ['1', '2', '3'], $this->adapter->index() );
		self::assertEquals( 'value2_updated', $this->adapter->get( '2' ) );
		self::assertEquals( 'value3', $this->adapter->get( '3' ) );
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

	public function test_construct_withPartitionName(): void
	{
		$resource	= ( new \ReflectionProperty( $this->adapter, 'resource' ) )->getValue( $this->adapter );
		self::assertInstanceOf( PartitionSession::class, $resource );
	}

	public function test_construct_withSessionObject(): void
	{
		$resource	= ( new \ReflectionProperty( $this->adapter, 'resource' ) )->getValue( $this->adapter );
		$adapter	= new SessionAdapter( $resource );
		self::assertSame( $resource, ( new \ReflectionProperty( $adapter, 'resource' ) )->getValue( $adapter ) );
	}

	//  --  PROTECTED  --  //

	/** @noinspection PhpUnhandledExceptionInspection */
	protected function setUp(): void
	{
		$this->adapter	= new SessionAdapter( 'cli' );
	}

	protected function tearDown(): void
	{
		$this->adapter->setContext( NULL );
		$this->adapter->clear();
	}
}