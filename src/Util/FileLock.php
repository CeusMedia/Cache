<?php
declare(strict_types=1);

/**
 *	Exclusive lock based on flock() on a lock file.
 *	@category		Library
 *	@package		CeusMedia_Cache_Util
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\Util;

use RuntimeException;

/**
 *	Exclusive lock based on flock() on a lock file.
 *
 *	The lock is held by the operating system and released automatically if the
 *	process dies, so stale locks cannot occur. The lock is reentrant within the
 *	same instance: nested calls of lock() need the same number of unlock() calls.
 *	The lock file itself is kept on disk on purpose: removing it would allow two
 *	processes to hold locks on different inodes at the same time.
 *
 *	@category		Library
 *	@package		CeusMedia_Cache_Util
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class FileLock
{
	/**	@var	string		$fileName */
	protected string $fileName;

	/**	@var	integer		$expiration		Not used anymore, kept for backwards compatibility */
	protected int $expiration;

	/**	@var	resource|NULL	$handle		File handle while lock is held */
	protected $handle			= NULL;

	/**	@var	integer		$depth			Nesting depth of lock calls */
	protected int $depth		= 0;

	/**
	 *	Constructor.
	 *	@access		public
	 *	@param		string		$fileName		Path of lock file
	 *	@param		integer		$expiration		Not used anymore, kept for backwards compatibility
	 *	@return		void
	 */
	public function __construct( string $fileName, int $expiration = 60 )
	{
		$this->fileName		= $fileName;
		$this->expiration	= abs( $expiration );
	}

	/**
	 *	Releases lock if still held.
	 *	@access		public
	 *	@return		void
	 */
	public function __destruct()
	{
		$this->release();
	}

	/**
	 *	Indicates whether the lock is held by this instance or by any other process.
	 *	@access		public
	 *	@return		boolean
	 */
	public function isLocked(): bool
	{
		if( NULL !== $this->handle )
			return TRUE;
		if( !file_exists( $this->fileName ) )
			return FALSE;
		$handle	= @fopen( $this->fileName, 'c' );
		if( FALSE === $handle )
			return FALSE;
		$gotLock	= flock( $handle, LOCK_EX | LOCK_NB );
		if( $gotLock )
			flock( $handle, LOCK_UN );
		fclose( $handle );
		return !$gotLock;
	}

	/**
	 *	Acquires exclusive lock, blocking until it is available.
	 *	@access		public
	 *	@return		void
	 *	@throws		RuntimeException	if lock file cannot be opened or locked
	 */
	public function lock(): void
	{
		if( NULL !== $this->handle ){
			$this->depth++;
			return;
		}
		$handle	= @fopen( $this->fileName, 'c' );
		if( FALSE === $handle )
			throw new RuntimeException( 'Cannot open lock file: '.$this->fileName );
		if( !flock( $handle, LOCK_EX ) ){
			fclose( $handle );
			throw new RuntimeException( 'Cannot acquire lock: '.$this->fileName );
		}
		$this->handle	= $handle;
		$this->depth	= 1;
	}

	/**
	 *	Releases lock (or one nesting level of it).
	 *	@access		public
	 *	@return		void
	 */
	public function unlock(): void
	{
		if( NULL === $this->handle )
			return;
		if( --$this->depth > 0 )
			return;
		$this->release();
	}

	//  --  PROTECTED  --  //

	protected function release(): void
	{
		if( NULL === $this->handle )
			return;
		flock( $this->handle, LOCK_UN );
		fclose( $this->handle );
		$this->handle	= NULL;
		$this->depth	= 0;
	}
}
