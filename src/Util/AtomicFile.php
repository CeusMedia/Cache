<?php
declare(strict_types=1);

/**
 *	Writes files atomically.
 *	@category		Library
 *	@package		CeusMedia_Cache_Util
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\Util;

use RuntimeException;

/**
 *	Writes files atomically, by writing to a temporary file in the same folder and renaming it.
 *	Readers will see either the old or the new content, but never a partially written file.
 *	@category		Library
 *	@package		CeusMedia_Cache_Util
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class AtomicFile
{
	/**
	 *	Writes content to file atomically.
	 *	@access		public
	 *	@static
	 *	@param		string		$fileName		Path of file to write
	 *	@param		string		$content		Content to write
	 *	@return		void
	 *	@throws		RuntimeException	if writing or renaming failed
	 */
	public static function write( string $fileName, string $content ): void
	{
		$tempName	= $fileName.'~'.bin2hex( random_bytes( 6 ) ).'.tmp';		//  '~' is not allowed in keys, so temporary files are never taken as cache entries
		if( FALSE === @file_put_contents( $tempName, $content ) )
			throw new RuntimeException( 'Writing file failed: '.$fileName );
		if( file_exists( $fileName ) ){
			$permissions	= @fileperms( $fileName );
			if( FALSE !== $permissions )
				@chmod( $tempName, $permissions & 0777 );
		}
		if( !@rename( $tempName, $fileName ) ){
			@unlink( $tempName );
			throw new RuntimeException( 'Writing file failed: '.$fileName );
		}
	}
}
