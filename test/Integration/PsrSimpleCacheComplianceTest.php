<?php
declare(strict_types=1);

namespace CeusMedia\CacheTest\Integration;

use CeusMedia\Cache\Adapter\Database;
use CeusMedia\Cache\Adapter\Folder;
use CeusMedia\Cache\Adapter\IniFile;
use CeusMedia\Cache\Adapter\JsonFile;
use CeusMedia\Cache\Adapter\Memcache;
use CeusMedia\Cache\Adapter\Memory;
use CeusMedia\Cache\Adapter\SerialFile;
use CeusMedia\Cache\Adapter\SerialFolder;
use CeusMedia\Cache\Adapter\Session;
use CeusMedia\Cache\SimpleCacheInterface;
use CeusMedia\CacheTest\TestCase;
use DateInterval;
use Generator;
use PDO;
use Psr\SimpleCache\InvalidArgumentException;

/**
 *	Checks PSR-16 behaviour, which is common to all storing adapters.
 */
class PsrSimpleCacheComplianceTest extends TestCase
{
	protected string $path;

	protected SimpleCacheInterface $adapter;

	/**
	 *	@return		array<string,array{0: string}>
	 */
	public static function provideAdapters(): array
	{
		$list	= [];
		foreach( ['Database', 'Folder', 'IniFile', 'JsonFile', 'Memcache', 'Memory', 'SerialFile', 'SerialFolder', 'Session'] as $name )
			$list[$name]	= [$name];
		return $list;
	}

	/**
	 *	@dataProvider	provideAdapters
	 */
	public function test_ttl( string $name ): void
	{
		$adapter	= $this->createAdapter( $name );
		self::assertTrue( $adapter->set( 'forever', 'a' ) );
		self::assertTrue( $adapter->set( 'later', 'b', 3600 ) );
		self::assertTrue( $adapter->set( 'laterInterval', 'c', new DateInterval( 'PT1H' ) ) );
		self::assertTrue( $adapter->set( 'short', 'd', 1 ) );
		self::assertSame( 'a', $adapter->get( 'forever' ) );
		self::assertSame( 'b', $adapter->get( 'later' ) );
		self::assertSame( 'c', $adapter->get( 'laterInterval' ) );
		self::assertSame( 'd', $adapter->get( 'short' ) );

		//  default expiration applies only if no TTL is given
		$adapter->setExpiration( 1 );
		$adapter->set( 'shortByDefault', 'e' );
		$adapter->set( 'explicit', 'f', 3600 );
		$adapter->setExpiration( 0 );
		self::assertSame( 'e', $adapter->get( 'shortByDefault' ) );

		//  zero or negative TTL: item must be removed
		self::assertTrue( $adapter->set( 'later', 'x', 0 ) );
		self::assertFalse( $adapter->has( 'later' ) );
		self::assertTrue( $adapter->set( 'laterInterval', 'x', -10 ) );
		self::assertSame( 'default', $adapter->get( 'laterInterval', 'default' ) );

		sleep( 2 );
		self::assertFalse( $adapter->has( 'short' ) );
		self::assertSame( 'default', $adapter->get( 'short', 'default' ) );
		self::assertFalse( $adapter->has( 'shortByDefault' ) );
		self::assertSame( 'a', $adapter->get( 'forever' ) );
		self::assertSame( 'f', $adapter->get( 'explicit' ) );
		$index	= $adapter->index();
		sort( $index );
		self::assertEquals( ['explicit', 'forever'], $index );
	}

	/**
	 *	@dataProvider	provideAdapters
	 */
	public function test_types( string $name ): void
	{
		$adapter	= $this->createAdapter( $name );
		$object		= new \stdClass();
		$object->a	= [1, 2];
		$values		= [
			'null'		=> NULL,
			'false'		=> FALSE,
			'empty'		=> '',
			'int'		=> 42,
			'float'		=> 1.5,
			'array'		=> ['x' => [1, 2], 3 => 'y'],
			'object'	=> $object,
		];
		self::assertTrue( $adapter->setMultiple( $values ) );
		foreach( $values as $key => $value ){
			self::assertTrue( $adapter->has( $key ), 'has '.$key );
			self::assertEquals( $value, $adapter->get( $key, 'default' ), 'get '.$key );
		}
		self::assertSame( NULL, $adapter->get( 'null', 'default' ) );
		self::assertSame( FALSE, $adapter->get( 'false', 'default' ) );
	}

	/**
	 *	@dataProvider	provideAdapters
	 */
	public function test_multiple_withGeneratorsAndDefault( string $name ): void
	{
		$adapter	= $this->createAdapter( $name );
		$values		= ( static function(): Generator{
			yield 'key1' => 'value1';
			yield 'key2' => 'value2';
		} )();
		self::assertTrue( $adapter->setMultiple( $values, 60 ) );

		$keys		= ( static function(): Generator{
			yield 'key1';
			yield 'missing';
		} )();
		self::assertSame( ['key1' => 'value1', 'missing' => 'default'], $adapter->getMultiple( $keys, 'default' ) );

		$keys		= ( static function(): Generator{
			yield 'key1';
			yield 'missing';
		} )();
		self::assertTrue( $adapter->deleteMultiple( $keys ) );
		self::assertSame( ['key1' => NULL, 'key2' => 'value2'], $adapter->getMultiple( ['key1', 'key2'] ) );
	}

	/**
	 *	@dataProvider	provideAdapters
	 */
	public function test_contextSeparation( string $name ): void
	{
		$adapter	= $this->createAdapter( $name );
		$adapter->set( 'abc', 'no context' );
		$adapter->setContext( 'a' );
		$adapter->set( 'bc', 'context a' );
		$adapter->setContext( 'ab' );
		$adapter->set( 'c', 'context ab' );

		$adapter->setContext( 'a' );
		self::assertSame( 'context a', $adapter->get( 'bc' ) );
		self::assertSame( ['bc'], $adapter->index() );
		$adapter->setContext( 'ab' );
		self::assertSame( 'context ab', $adapter->get( 'c' ) );
		self::assertSame( ['c'], $adapter->index() );
		self::assertTrue( $adapter->clear() );
		self::assertSame( [], $adapter->index() );

		$adapter->setContext( 'a' );
		self::assertSame( 'context a', $adapter->get( 'bc' ), 'Clearing a context must not affect others' );
		$adapter->setContext( NULL );
		self::assertSame( 'no context', $adapter->get( 'abc' ) );
		self::assertSame( ['abc'], $adapter->index(), 'Index without context must not list keys of contexts' );
	}

	/**
	 *	@dataProvider	provideAdapters
	 */
	public function test_clearSemantics( string $name ): void
	{
		$adapter	= $this->createAdapter( $name );
		$nested		= $adapter instanceof Folder ? 'a/b' : 'a:b';
		$contexts	= [NULL => 'root', 'a' => 'a', $nested => 'nested', 'c' => 'c'];
		foreach( $contexts as $context => $value ){
			$adapter->setContext( '' !== $context ? $context : NULL );
			$adapter->set( 'key', $value );
		}

		$adapter->setContext( 'a' );
		self::assertTrue( $adapter->clear() );
		self::assertSame( [], $adapter->index() );
		$adapter->setContext( $nested );
		self::assertSame( 'nested', $adapter->get( 'key' ), 'Clearing a context must keep nested contexts' );
		$adapter->setContext( 'c' );
		self::assertSame( 'c', $adapter->get( 'key' ) );
		$adapter->setContext( NULL );
		self::assertSame( 'root', $adapter->get( 'key' ) );

		self::assertTrue( $adapter->clear() );
		foreach( $contexts as $context => $value ){
			$adapter->setContext( '' !== $context ? $context : NULL );
			self::assertFalse( $adapter->has( 'key' ), 'Clearing without context must remove all contexts' );
		}
	}

	/**
	 *	@dataProvider	provideAdapters
	 */
	public function test_delete_missingKey( string $name ): void
	{
		$adapter	= $this->createAdapter( $name );
		self::assertTrue( $adapter->delete( 'missing' ) );
		self::assertTrue( $adapter->deleteMultiple( ['missing1', 'missing2'] ) );
	}

	/**
	 *	@return		array<string,array{0: string}>
	 */
	public static function provideInvalidKeys(): array
	{
		$list	= [];
		foreach( ['', 'a{b', 'a}b', 'a(b', 'a)b', 'a/b', 'a\\b', 'a@b', 'a:b', "a\xE2b"] as $key )
			$list['' !== $key ? bin2hex( $key ) : 'empty']	= [$key];
		return $list;
	}

	/**
	 *	@dataProvider	provideInvalidKeys
	 */
	public function test_invalidKeys( string $key ): void
	{
		$adapter	= $this->createAdapter( 'Memory' );
		foreach( [
			fn() => $adapter->get( $key ),
			fn() => $adapter->set( $key, 1 ),
			fn() => $adapter->has( $key ),
			fn() => $adapter->delete( $key ),
			fn() => $adapter->getMultiple( ['valid', $key] ),
			fn() => $adapter->setMultiple( ['valid' => 1, $key => 2] ),
			fn() => $adapter->deleteMultiple( ['valid', $key] ),
		] as $nr => $callback ){
			try{
				$callback();
				self::fail( 'Call #'.$nr.' should throw for key "'.$key.'"' );
			}
			catch( InvalidArgumentException $e ){
				self::assertInstanceOf( InvalidArgumentException::class, $e );
			}
		}
		self::assertFalse( $adapter->has( 'valid' ), 'Nothing must be stored, if any key is invalid' );
	}

	public function test_invalidKeyType(): void
	{
		$this->expectException( InvalidArgumentException::class );
		$keys	= ( static function(): Generator{
			yield new \stdClass();
		} )();
		//  invalid key type on purpose
		$this->createAdapter( 'Memory' )->getMultiple( $keys );		// @phpstan-ignore argument.type
	}

	//  --  PROTECTED  --  //

	protected function createAdapter( string $name ): SimpleCacheInterface
	{
		$this->adapter	= match( $name ){
			'Database'		=> $this->createDatabaseAdapter(),
			'Folder'		=> new Folder( $this->path.'folder' ),
			'IniFile'		=> new IniFile( $this->path.'cache.ini' ),
			'JsonFile'		=> new JsonFile( $this->path.'cache.json' ),
			'Memcache'		=> $this->createMemcacheAdapter(),
			'Memory'		=> new Memory( NULL ),
			'SerialFile'	=> new SerialFile( $this->path.'cache.serial' ),
			'SerialFolder'	=> new SerialFolder( $this->path.'serialFolder' ),
			'Session'		=> new Session( 'psr-test' ),
			default			=> throw new \InvalidArgumentException( 'Unknown adapter: '.$name ),
		};
		$this->adapter->clear();
		return $this->adapter;
	}

	protected function createMemcacheAdapter(): Memcache
	{
		if( !class_exists( 'Memcache', FALSE ) )
			self::markTestSkipped( 'Memcache extension not available' );
		$socket	= @fsockopen( 'localhost', 11211, $errorCode, $errorMessage, 1 );
		if( FALSE === $socket )
			self::markTestSkipped( 'Memcache server not available' );
		fclose( $socket );
		return new Memcache( 'localhost:11211' );
	}

	protected function createDatabaseAdapter(): Database
	{
		$pdo	= new PDO( 'sqlite::memory:' );
		$pdo->exec( 'CREATE TABLE cache (context TEXT, hash TEXT, value TEXT, timestamp INT, expiration INT)' );
		return new Database( [$pdo, 'cache'] );
	}

	protected function setUp(): void
	{
		$this->path	= $this->pathTests.'data/tmp/psr/';
		if( !is_dir( $this->path ) )
			mkdir( $this->path, 0777, TRUE );
	}

	protected function tearDown(): void
	{
		if( isset( $this->adapter ) )
			$this->adapter->clear();
		$this->removeFolder( $this->path );
	}

	protected function removeFolder( string $path ): void
	{
		if( !is_dir( $path ) )
			return;
		$entries	= scandir( $path );
		if( FALSE === $entries )
			return;
		foreach( array_diff( $entries, ['.', '..'] ) as $entry ){
			$entryPath	= $path.'/'.$entry;
			is_dir( $entryPath ) ? $this->removeFolder( $entryPath ) : unlink( $entryPath );
		}
		rmdir( $path );
	}
}
