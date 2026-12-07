<?php
declare(strict_types=1);

namespace CeusMedia\CacheTest\Integration;

use ArrayObject;
use CeusMedia\Cache\Adapter\Database;
use CeusMedia\Cache\Adapter\Folder;
use CeusMedia\Cache\Adapter\JsonFile;
use CeusMedia\Cache\Adapter\SerialFile;
use CeusMedia\Cache\Adapter\SerialFolder;
use CeusMedia\Cache\Encoder\Serial as SerialEncoder;
use CeusMedia\Cache\SimpleCache\InvalidArgumentException;
use CeusMedia\CacheTest\TestCase;
use PDO;

/**
 *	Checks handling of special keys, values and broken storage files.
 */
class RobustnessTest extends TestCase
{
	protected string $path;

	public function test_serialFolder_keysEncodingToSlash(): void
	{
		$cache	= new SerialFolder( $this->path.'serialFolder' );
		self::assertTrue( $cache->set( 'ao–', 1 ) );											//  standard base64 would contain "/"
		$cache	= new SerialFolder( $this->path.'serialFolder' );
		self::assertSame( 1, $cache->get( 'ao–' ) );
		self::assertSame( ['ao–'], $cache->index() );
	}

	public function test_serialFolder_tooLongKey(): void
	{
		$cache	= new SerialFolder( $this->path.'serialFolder' );
		self::assertTrue( $cache->set( str_repeat( 'a', 150 ), 1 ) );
		$this->expectException( InvalidArgumentException::class );
		$cache->set( str_repeat( 'a', 200 ), 1 );
	}

	/**
	 *	@return		array<string,array{0: string, 1: string}>
	 */
	public static function provideBrokenFiles(): array
	{
		return [
			'SerialFile empty'		=> ['SerialFile', ''],
			'SerialFile corrupt'	=> ['SerialFile', 'a:1:{broken'],
			'JsonFile empty'		=> ['JsonFile', ''],
			'JsonFile corrupt'		=> ['JsonFile', '{not json'],
		];
	}

	/**
	 *	@dataProvider	provideBrokenFiles
	 */
	public function test_brokenFile_isRepaired( string $type, string $content ): void
	{
		$fileName	= $this->path.'broken.'.strtolower( $type );
		file_put_contents( $fileName, $content );
		$cache		= 'SerialFile' === $type ? new SerialFile( $fileName ) : new JsonFile( $fileName );
		$warnings	= $this->collectWarnings( function() use ( $cache ): void{
			self::assertSame( 'default', $cache->get( 'key1', 'default' ) );
			self::assertSame( [], $cache->index() );
			self::assertTrue( $cache->set( 'key1', 'value1' ) );
		} );
		self::assertSame( [], $warnings );
		self::assertSame( 'value1', $cache->get( 'key1' ) );
	}

	public function test_jsonFile_binaryStrings(): void
	{
		$cache	= new JsonFile( $this->path.'cache.json' );
		$value	= "M\xfcller \xff\xfe\x00";
		self::assertTrue( $cache->set( 'key1', $value ) );
		self::assertSame( $value, $cache->get( 'key1' ) );
	}

	public function test_jsonFile_respectsAllowedClasses(): void
	{
		$cache	= new JsonFile( $this->path.'cache.json' );
		$cache->set( 'key1', new ArrayObject( [1] ) );
		try{
			SerialEncoder::setAllowedClasses( FALSE );
			self::assertInstanceOf( \__PHP_Incomplete_Class::class, $cache->get( 'key1' ) );
		}
		finally{
			SerialEncoder::setAllowedClasses( TRUE );
		}
		self::assertInstanceOf( ArrayObject::class, $cache->get( 'key1' ) );
	}

	public function test_folder_foreignFilesWithoutWarnings(): void
	{
		$cache	= new Folder( $this->path.'folder' );
		file_put_contents( $this->path.'folder/README', 'not a cache entry' );
		$cache->set( 'key1', 'value1' );
		$warnings	= $this->collectWarnings( function() use ( $cache ): void{
			self::assertSame( ['key1'], $cache->index() );
			self::assertSame( 'default', $cache->get( 'README', 'default' ) );
		} );
		self::assertSame( [], $warnings );
		self::assertFileExists( $this->path.'folder/README', 'Foreign files must be kept' );
	}

	public function test_folder_keyAndContextWithSameName(): void
	{
		$cache	= new Folder( $this->path.'folder' );
		$cache->setContext( 'foo' );
		$cache->set( 'key', 'in context' );
		$cache->setContext( NULL );
		self::assertTrue( $cache->set( 'foo', 'key' ) );
		self::assertSame( 'key', $cache->get( 'foo' ) );
		self::assertSame( ['foo'], $cache->index() );
		$cache->setContext( 'foo' );
		self::assertSame( 'in context', $cache->get( 'key' ) );
	}

	public function test_folder_contextClearedByOtherInstance(): void
	{
		$cache1	= new Folder( $this->path.'folder', 'ctx' );
		$cache2	= new Folder( $this->path.'folder' );
		$cache1->set( 'key', 'value1' );
		$cache2->clear();
		self::assertFalse( $cache1->has( 'key' ) );
		self::assertTrue( $cache1->set( 'key', 'value2' ), 'Context folder must be created again' );
		self::assertSame( 'value2', $cache1->get( 'key' ) );
	}

	public function test_database_setExistingKey(): void
	{
		$pdo	= new PDO( 'sqlite::memory:' );
		$pdo->exec( 'CREATE TABLE cache (context TEXT, hash TEXT, value BLOB, timestamp INT, expiration INT, PRIMARY KEY (context, hash))' );
		$cache	= new Database( [$pdo, 'cache'] );
		self::assertTrue( $cache->set( 'key1', 'a' ) );
		self::assertTrue( $cache->set( 'key1', 'b' ) );
		self::assertTrue( $cache->set( 'key1', 'b' ) );										//  no changed rows on update
		self::assertSame( 'b', $cache->get( 'key1' ) );
		$statement	= $pdo->query( 'SELECT COUNT(*) FROM cache' );
		self::assertNotFalse( $statement );
		self::assertSame( 1, (int) $statement->fetchColumn() );
	}

	public function test_database_duplicateRowsReturnNewest(): void
	{
		$pdo	= new PDO( 'sqlite::memory:' );
		$pdo->exec( 'CREATE TABLE cache (context TEXT, hash TEXT, value BLOB, timestamp INT, expiration INT)' );
		$pdo->exec( "INSERT INTO cache VALUES ('', 'key1', 'i:1;', 100, 0), ('', 'key1', 'i:2;', 200, 0)" );
		self::assertSame( 2, ( new Database( [$pdo, 'cache'] ) )->get( 'key1' ) );
	}

	//  --  PROTECTED  --  //

	/**
	 *	@return		array<string>		Messages of warnings and notices
	 */
	protected function collectWarnings( callable $callback ): array
	{
		$warnings	= [];
		set_error_handler( static function( int $level, string $message ) use ( &$warnings ): bool{
			$warnings[]	= $message;
			return TRUE;
		} );
		try{
			$callback();
		}
		finally{
			restore_error_handler();
		}
		return $warnings;
	}

	protected function setUp(): void
	{
		$this->path	= $this->pathTests.'data/tmp/robustness/';
		if( !is_dir( $this->path ) )
			mkdir( $this->path, 0777, TRUE );
	}

	protected function tearDown(): void
	{
		$this->removeFolder( rtrim( $this->path, '/' ) );
	}

	protected function removeFolder( string $path ): void
	{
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
