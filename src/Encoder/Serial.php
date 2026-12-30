<?php
declare(strict_types=1);

/**
 *	Encoder adapter for PHP serialize.
 *	@category		Library
 *	@package		CeusMedia_Cache_Encoder
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\Encoder;

/**
 *	Encoder adapter for PHP serialize.
 *	@category		Library
 *	@package		CeusMedia_Cache_Encoder
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
class Serial extends AbstractEncoder implements EncoderInterface
{
	/**	@var	array<class-string>|bool	$allowedClasses		Classes allowed to be unserialized, TRUE for all, FALSE for none */
	protected static array|bool $allowedClasses	= TRUE;

	/**
	 *	Decode value, coming from cache storage.
	 *	Objects are restored only for allowed classes, others become __PHP_Incomplete_Class.
	 *	@access		public
	 *	@static
	 *	@param		string		$content		Encoded value
	 *	@return		mixed		Decoded value
	 */
	public static function decode( string $content ): mixed
	{
		return unserialize( $content, ['allowed_classes' => static::$allowedClasses] );
	}

	/**
	 *	Returns classes allowed to be unserialized.
	 *	@access		public
	 *	@static
	 *	@return		array<class-string>|bool
	 */
	public static function getAllowedClasses(): array|bool
	{
		return static::$allowedClasses;
	}

	/**
	 *	Restricts classes allowed to be unserialized.
	 *	Recommended, if cache storage can be written by others (e.g. a shared Redis, Memcache or database),
	 *	since unserializing objects of arbitrary classes can lead to object injection.
	 *	Default: TRUE (all classes, as PSR-16 requires support of objects).
	 *	@access		public
	 *	@static
	 *	@param		array<class-string>|bool	$allowedClasses		List of class names, TRUE for all, FALSE for none
	 *	@return		void
	 */
	public static function setAllowedClasses( array|bool $allowedClasses ): void
	{
		static::$allowedClasses	= $allowedClasses;
	}

	/**
	 *	Encode value, going into cache storage.
	 *	@access		public
	 *	@static
	 *	@param		mixed		$content		Decoded value
	 *	@return		string		Encoded value
	 */
	public static function encode( mixed $content ): string
	{
		return serialize( $content );
	}
}
