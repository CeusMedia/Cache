<?php
declare(strict_types=1);

namespace CeusMedia\CacheTest\Unit\Util;

use CeusMedia\Cache\Util\AtomicFile;
use CeusMedia\CacheTest\TestCase;
use RuntimeException;

class AtomicFileTest extends TestCase
{
	protected string $path;

	public function test_write(): void
	{
		AtomicFile::write( $this->path.'file', 'content1' );
		self::assertSame( 'content1', file_get_contents( $this->path.'file' ) );
		AtomicFile::write( $this->path.'file', 'content2' );
		self::assertSame( 'content2', file_get_contents( $this->path.'file' ) );
		self::assertSame( ['file'], array_values( array_diff( (array) scandir( $this->path ), ['.', '..'] ) ), 'No temporary files must be left' );
	}

	public function test_write_withException(): void
	{
		$this->expectException( RuntimeException::class );
		AtomicFile::write( $this->path.'notExisting/file', 'content' );
	}

	protected function setUp(): void
	{
		$this->path	= sys_get_temp_dir().'/ceusmedia-cache-atomic-'.getmypid().'/';
		@mkdir( $this->path );
	}

	protected function tearDown(): void
	{
		$files	= glob( $this->path.'*' );
		foreach( FALSE !== $files ? $files : [] as $file )
			@unlink( $file );
		@rmdir( $this->path );
	}
}
