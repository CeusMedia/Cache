<?php
declare(strict_types=1);

namespace CeusMedia\CacheTest\Integration;

use CeusMedia\Cache\SimpleCache\Factory as SimpleCacheFactory;
use CeusMedia\CacheTest\TestCase;

/**
 *	Checks that adapters storing all entries in one file do not lose updates of parallel processes.
 */
class ConcurrencyTest extends TestCase
{
	protected const WORKERS		= 4;
	protected const ITERATIONS	= 25;

	protected string $path;

	/**
	 *	@return		array<string,array{0: string, 1: string}>
	 */
	public static function provideAdapters(): array
	{
		return [
			'IniFile'		=> ['IniFile', 'cache.ini'],
			'JsonFile'		=> ['JsonFile', 'cache.json'],
			'SerialFile'	=> ['SerialFile', 'cache.serial'],
		];
	}

	/**
	 *	@dataProvider	provideAdapters
	 */
	public function test_parallelWrites_loseNoUpdates( string $type, string $fileName ): void
	{
		if( !function_exists( 'proc_open' ) )
			self::markTestSkipped( 'proc_open not available' );

		$filePath	= $this->path.$fileName;
		$code		= <<<'PHP'
			require $argv[1];
			$cache = \CeusMedia\Cache\SimpleCache\Factory::createStorage( $argv[2], $argv[3] );
			for( $i = 0; $i < (int) $argv[5]; $i++ )
				$cache->set( 'w'.$argv[4].'_'.$i, $i );
			PHP;

		$processes	= [];
		for( $worker = 0; $worker < self::WORKERS; $worker++ ){
			$command	= [PHP_BINARY, '-r', $code, $this->pathLibrary.'vendor/autoload.php', $type, $filePath, (string) $worker, (string) self::ITERATIONS];
			$process	= proc_open( $command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes );
			self::assertIsResource( $process );
			$processes[]	= [$process, $pipes];
		}
		foreach( $processes as [$process, $pipes] ){
			$output	= stream_get_contents( $pipes[1] ).stream_get_contents( $pipes[2] );
			fclose( $pipes[1] );
			fclose( $pipes[2] );
			self::assertSame( 0, proc_close( $process ), $output );
		}

		$cache	= SimpleCacheFactory::createStorage( $type, $filePath );
		self::assertCount( self::WORKERS * self::ITERATIONS, $cache->index() );
		self::assertSame( self::ITERATIONS - 1, $cache->get( 'w'.( self::WORKERS - 1 ).'_'.( self::ITERATIONS - 1 ) ) );
	}

	protected function setUp(): void
	{
		$this->path	= $this->pathTests.'data/tmp/concurrency/';
		if( !is_dir( $this->path ) )
			mkdir( $this->path, 0777, TRUE );
	}

	protected function tearDown(): void
	{
		$files	= glob( $this->path.'*' );
		foreach( FALSE !== $files ? $files : [] as $file )
			@unlink( $file );
		@rmdir( $this->path );
	}
}
