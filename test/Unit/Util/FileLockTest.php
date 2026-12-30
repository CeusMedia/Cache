<?php
declare(strict_types=1);

namespace CeusMedia\CacheTest\Unit\Util;

use CeusMedia\Cache\Util\FileLock;
use CeusMedia\CacheTest\TestCase;

class FileLockTest extends TestCase
{
	protected string $fileName;

	public function test_lock_unlock(): void
	{
		$lock	= new FileLock( $this->fileName );
		self::assertFalse( $lock->isLocked() );
		$lock->lock();
		self::assertTrue( $lock->isLocked() );
		self::assertTrue( ( new FileLock( $this->fileName ) )->isLocked() );
		$lock->unlock();
		self::assertFalse( $lock->isLocked() );
		self::assertFalse( ( new FileLock( $this->fileName ) )->isLocked() );
	}

	public function test_lock_isReentrant(): void
	{
		$lock	= new FileLock( $this->fileName );
		$lock->lock();
		$lock->lock();
		$lock->unlock();
		self::assertTrue( ( new FileLock( $this->fileName ) )->isLocked() );
		$lock->unlock();
		self::assertFalse( ( new FileLock( $this->fileName ) )->isLocked() );
	}

	public function test_unlock_withoutLock(): void
	{
		$lock	= new FileLock( $this->fileName );
		$lock->unlock();
		self::assertFalse( $lock->isLocked() );
	}

	protected function setUp(): void
	{
		$this->fileName	= sys_get_temp_dir().'/ceusmedia-cache-filelock-test-'.getmypid().'.lock';
	}

	protected function tearDown(): void
	{
		@unlink( $this->fileName );
	}
}
