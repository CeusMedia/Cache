<?php
/** @noinspection PhpMultipleClassDeclarationsInspection */
declare(strict_types=1);

/**
 *	Adapter abstraction, adding some magic to the storage engine instance.
 *	@category		Library
 *	@package		CeusMedia_Cache
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\Adapter;

use ArrayAccess;
use CeusMedia\Cache\Encoder\EncoderInterface;
use CeusMedia\Cache\Encoder\SupportException as EncoderSupportException;
use CeusMedia\Cache\SimpleCache\Exception as SimpleCacheException;
use CeusMedia\Cache\SimpleCacheInterface;
use CeusMedia\Cache\SimpleCache\InvalidArgumentException as SimpleCacheInvalidArgumentException;
use DateInterval;
use DateTimeImmutable;

/**
 *	Adapter abstraction, adding some magic to the storage engine instance.
 *	@property		mixed		$key1
 *	@category		Library
 *	@package		CeusMedia_Cache
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
abstract class AbstractAdapter implements ArrayAccess, SimpleCacheInterface
{
	/** @var		string|NULL			$context			... */
	protected ?string $context			= NULL;

	/** @var		array				$enabledEncoders	List of allowed encoder classes */
	protected array $enabledEncoders	= [];

	/** @var		string|NULL			$encoder			... */
	protected ?string $encoder			= NULL;

	/** @var		integer				$expiration			... */
	protected int $expiration			= 0;

	/** @var		string				$regexKey			Regular expression a key must match (PSR-16: reserved characters {}()/\@: are not supported) */
	protected string $regexKey			= '@^[a-z0-9_.\[\]–-]+$@iu';

	/**
	 *	Returns a data pair value by its key or NULL if pair not found.
	 *	@access		public
	 *	@param		string		$key		Data pair key
	 *	@return		mixed
	 *	@throws		SimpleCacheInvalidArgumentException	if given key is invalid
	 *	@throws		SimpleCacheException				if reading data failed
	 */
	public function __get( string $key )
	{
		return $this->get( $key );
	}

	/**
	 *	Indicates whether a data pair is stored by its key.
	 *	@access		public
	 *	@param		string		$key		Data pair key
	 *	@return		boolean
	 *	@throws		SimpleCacheInvalidArgumentException	if given key is invalid
	 *	@throws		SimpleCacheException				if reading data failed
	 */
	public function __isset( string $key )
	{
		return $this->has( $key );
	}

	/**
	 *	Adds or updates a data pair.
	 *	@access		public
	 *	@param		string		$key		Data pair key
	 *	@param		mixed		$value		Data pair value
	 *	@return		void
	 *	@throws		SimpleCacheInvalidArgumentException	if given key is invalid
	 *	@throws		SimpleCacheException				if writing data failed
	 */
	public function __set( string $key, mixed $value )
	{
		$this->set( $key, $value );
	}

	/**
	 *	Removes data pair from storage by its key.
	 *	@access		public
	 *	@param		string		$key		Data pair key
	 *	@return		void
	 *	@throws		SimpleCacheInvalidArgumentException	if given key is invalid
	 *	@throws		SimpleCacheException				if writing data failed
	 */
	public function __unset( string $key ): void
	{
		$this->delete( $key );
	}

	/**
	 *	Indicates whether a data pair is stored by its key.
	 *	@access		public
	 *	@param		mixed		$offset		Data pair key
	 *	@return		boolean
	 *	@throws		SimpleCacheInvalidArgumentException	if given key is invalid
	 */
	public function offsetExists( mixed $offset ): bool
	{
		return $this->has( strval( $offset ) );
	}

	/**
	 *	Returns a data pair value by its key or NULL if pair not found.
	 *	@access		public
	 *	@param		mixed		$offset		Data pair key
	 *	@return		mixed
	 *	@throws		SimpleCacheInvalidArgumentException	if given key is invalid
	 *	@throws		SimpleCacheException				if reading data failed
	 */
	public function offsetGet( mixed $offset ): mixed
	{
		return $this->get( strval( $offset ) );
	}

	/**
	 *	Adds or updates a data pair.
	 *	@access		public
	 *	@param		mixed		$offset		Data pair key
	 *	@param		mixed		$value		Data pair value
	 *	@return		void
	 *	@throws		SimpleCacheInvalidArgumentException	if given key is invalid
	 *	@throws		SimpleCacheException				if writing data failed
	 */
	public function offsetSet( mixed $offset, mixed $value ): void
	{
		$this->set( strval( $offset ), $value );
	}

	/**
	 *	Removes data pair from storage by its key.
	 *	@access		public
	 *	@param		mixed		$offset		Data pair key
	 *	@return		void
	 *	@throws		SimpleCacheInvalidArgumentException	if given key is invalid
	 *	@throws		SimpleCacheException				if writing data failed
	 */
	public function offsetUnset( mixed $offset ): void
	{
		$this->delete( strval( $offset ) );
	}

	/**
	 *	Returns current context within storage.
	 *	@access		public
	 *	@return		string|NULL
	 */
	public function getContext(): ?string
	{
		return $this->context;
	}

	/**
	 *	Returns current encoder class.
	 *	@access		public
	 *	@return		string|NULL
	 */
	public function getEncoder(): ?string
	{
		return $this->encoder;
	}

	/**
	 *	Returns data lifetime in seconds or expiration timestamp.
	 *	@access		public
	 *	@return		int
	 */
	public function getExpiration(): int
	{
		return $this->expiration;
	}

	/**
	 *	Obtains multiple cache items by their unique keys.
	 *
	 *	@param		iterable	$keys		A list of keys that can obtained in a single operation.
	 *	@param		mixed		$default	Default value to return for keys that do not exist.
	 *	@return		array<string,mixed>		A list of key => value pairs. Cache keys that do not exist or are stale will have $default as value.
	 *	@throws		SimpleCacheInvalidArgumentException	if given key is invalid
	 *	@throws		SimpleCacheException				if reading data failed
	 */
	public function getMultiple( iterable $keys, mixed $default = NULL ): array
	{
		$list	= [];
		foreach( $this->normalizeKeys( $keys ) as $key )
			$list[$key]	= $this->get( $key, $default );
		return $list;
	}

	/**
	 *	Deletes multiple cache items in a single operation.
	 *	@param		iterable		$keys		A list of string-based keys to be deleted.
	 *	@return		bool			True if the items were successfully removed. False if there was an error.
	 *	@throws		SimpleCacheInvalidArgumentException	if any of the given keys is invalid
	 *	@throws		SimpleCacheException				if deleting data failed
	 */
	public function deleteMultiple( iterable $keys ): bool
	{
		foreach( $this->normalizeKeys( $keys ) as $key )
			$this->delete( $key );
		return TRUE;
	}

	/**
	 *	Sets context within storage.
	 *	@access		public
	 *	@param		string|NULL		$context		Context within storage
	 *	@return		SimpleCacheInterface
	 */
	public function setContext( ?string $context = NULL ): SimpleCacheInterface
	{
		$this->context = $context;
		return $this;
	}

	public function setEncoder( string $className ): SimpleCacheInterface
	{
		if( !is_a( $className, EncoderInterface::class, TRUE ) )
			throw new EncoderSupportException( 'Encoder class "'.$className.'" must implement '.EncoderInterface::class );
		$enabledAll = 0 === count( $this->enabledEncoders );
		$enabledThis = in_array( $className, $this->enabledEncoders, TRUE );
		if( !$enabledAll && !$enabledThis )
			throw new EncoderSupportException( 'This encoder is not enabled for this adapter' );
		$className::checkSupport();
		$this->encoder = $className;
		return $this;
	}

	/**
	 *	Sets data life time in seconds or expiration timestamp.
	 *	@access		public
	 *	@param		integer		$expiration	Data lifetime in seconds or expiration timestamp
	 *	@return		SimpleCacheInterface
	 */
	public function setExpiration( int $expiration ): SimpleCacheInterface
	{
		$this->expiration	= abs( $expiration );
		return $this;
	}

	/**
	 *	Persists a set of key => value pairs in the cache, with an optional TTL.
	 *
	 *	@param		iterable				$values		A list of key => value pairs for a multiple-set operation.
	 *	@param		DateInterval|int|NULL	$ttl		Optional. The TTL value of this item. If no value is sent and
	 *													the driver supports TTL then the library may set a default value
	 *													for it or let the driver take care of that.
	 *	@return		bool		True on success and false on failure.
	 *	@throws		SimpleCacheInvalidArgumentException	if any of the given keys is invalid
	 *	@throws		SimpleCacheException				if writing data failed
	 */
	public function setMultiple( iterable $values, DateInterval|int|null $ttl = NULL ): bool
	{
		$result	= TRUE;
		foreach( $this->normalizeValues( $values ) as $key => $value )
			$result	= $this->set( (string) $key, $value, $ttl ) && $result;
		return $result;
	}

	//  --  PROTECTED  --  //

	/**
	 *	@param		string		$key
	 *	@return		bool
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value
	 */
	protected function checkKey( string $key ): bool
	{
		if( 1 !== preg_match( $this->regexKey, $key ) )
			throw new SimpleCacheInvalidArgumentException( 'Invalid key: '.$key );
		if( !$this->isSafePath( $key ) )
			throw new SimpleCacheInvalidArgumentException( 'Invalid key (path traversal): '.$key );
		return TRUE;
	}

	/**
	 *	Returns prefix for keys within storage, built from context.
	 *	Context and key are separated by a colon, which is not allowed in keys (PSR-16),
	 *	so contexts like "a" with key "bc" and "ab" with key "c" cannot collide.
	 *	@access		protected
	 *	@return		string
	 */
	protected function getKeyPrefix(): string
	{
		$context	= $this->context ?? '';
		if( '' === $context || str_ends_with( $context, ':' ) )
			return $context;
		return $context.':';
	}

	/**
	 *	Extracts key from full key in storage, if it belongs to current context.
	 *	Returns NULL for keys of other contexts (including sub contexts) or keys not written by this library.
	 *	@access		protected
	 *	@param		string		$fullKey		Key in storage, including context prefix
	 *	@return		string|NULL
	 */
	protected function extractKeyOfContext( string $fullKey ): ?string
	{
		$prefix	= $this->getKeyPrefix();
		if( !str_starts_with( $fullKey, $prefix ) )
			return NULL;
		$key	= substr( $fullKey, strlen( $prefix ) );
		return 1 === preg_match( $this->regexKey, $key ) ? $key : NULL;
	}

	/**
	 *	Indicates whether a key in storage is to be removed by clear().
	 *	Without context, all entries (of all contexts) are removed.
	 *	With context, only entries of this context are removed, but not entries of nested contexts.
	 *	@access		protected
	 *	@param		string		$fullKey		Key in storage, including context prefix
	 *	@return		bool
	 */
	protected function isKeyToClear( string $fullKey ): bool
	{
		if( '' === $this->getKeyPrefix() )
			return TRUE;
		return NULL !== $this->extractKeyOfContext( $fullKey );
	}

	/**
	 *	Converts a TTL to a relative number of seconds, following PSR-16:
	 *	If no TTL is given, the adapter's default expiration is used (0 = no expiration).
	 *	A date interval is resolved relative to now.
	 *	Result NULL means "no expiration", a result of 0 or below means "already expired".
	 *	@access		protected
	 *	@param		DateInterval|int|NULL	$ttl		TTL in seconds or as date interval
	 *	@return		int|NULL				TTL in seconds or NULL for no expiration
	 */
	protected function getTtlInSeconds( DateInterval|int|null $ttl ): ?int
	{
		if( NULL === $ttl )
			return 0 !== $this->expiration ? $this->expiration : NULL;
		if( $ttl instanceof DateInterval ){
			$now	= new DateTimeImmutable();
			return $now->add( $ttl )->getTimestamp() - $now->getTimestamp();
		}
		return $ttl;
	}

	/**
	 *	Converts a TTL to an absolute expiration timestamp.
	 *	@access		protected
	 *	@param		DateInterval|int|NULL	$ttl		TTL in seconds or as date interval
	 *	@return		int|NULL				Expiration timestamp or NULL for no expiration
	 */
	protected function getExpiresAt( DateInterval|int|null $ttl ): ?int
	{
		$seconds	= $this->getTtlInSeconds( $ttl );
		return NULL !== $seconds ? time() + $seconds : NULL;
	}

	/**
	 *	Indicates whether an expiration timestamp has been reached.
	 *	@access		protected
	 *	@param		int|NULL		$expiresAt		Expiration timestamp or NULL for no expiration
	 *	@return		bool
	 */
	protected function isExpiredAt( ?int $expiresAt ): bool
	{
		return NULL !== $expiresAt && $expiresAt <= time();
	}

	/**
	 *	Validates and normalizes a list of keys given as iterable (array or Traversable, like generators).
	 *	The iterable is traversed only once.
	 *	@access		protected
	 *	@param		iterable		$keys		List of keys
	 *	@return		array<string>	List of valid keys
	 *	@throws		SimpleCacheInvalidArgumentException	if any of the given keys is invalid
	 */
	protected function normalizeKeys( iterable $keys ): array
	{
		$list	= [];
		foreach( $keys as $key )
			$list[]	= $this->normalizeKey( $key );
		return $list;
	}

	/**
	 *	Validates a key and returns it as string.
	 *	Integers are accepted, since PHP converts numeric array keys to integers.
	 *	@access		protected
	 *	@param		mixed		$key		Key to validate
	 *	@return		string
	 *	@throws		SimpleCacheInvalidArgumentException	if the key is invalid
	 */
	protected function normalizeKey( mixed $key ): string
	{
		if( is_int( $key ) )
			$key	= (string) $key;
		if( !is_string( $key ) )
			throw new SimpleCacheInvalidArgumentException( 'Invalid key type: '.get_debug_type( $key ) );
		$this->checkKey( $key );
		return $key;
	}

	/**
	 *	Validates and normalizes a map of keys and values given as iterable.
	 *	The iterable is traversed only once.
	 *	@access		protected
	 *	@param		iterable		$values		Map of keys and values
	 *	@return		array<int|string,mixed>	Keys may be integers, since PHP converts numeric string keys
	 *	@throws		SimpleCacheInvalidArgumentException	if any of the given keys is invalid
	 */
	protected function normalizeValues( iterable $values ): array
	{
		$list	= [];
		foreach( $values as $key => $value )
			$list[$this->normalizeKey( $key )]	= $value;
		return $list;
	}

	/**
	 *	Wraps a value together with its expiration timestamp into an envelope to store.
	 *	@access		protected
	 *	@param		mixed		$value			Value to store
	 *	@param		int|NULL	$expiresAt		Expiration timestamp or NULL for no expiration
	 *	@return		array{expires: int|NULL, value: mixed}
	 */
	protected function wrapValue( mixed $value, ?int $expiresAt ): array
	{
		return ['expires' => $expiresAt, 'value' => $value];
	}

	/**
	 *	Unwraps a stored envelope.
	 *	Returns FALSE as hit flag if the envelope is invalid (e.g. old storage format) or expired.
	 *	@access		protected
	 *	@param		mixed		$envelope		Stored envelope
	 *	@return		array{0: bool, 1: mixed}	Pair of hit flag and value
	 */
	protected function unwrapValue( mixed $envelope ): array
	{
		if( !$this->isEnvelope( $envelope ) )
			return [FALSE, NULL];
		/** @var array{expires: int|NULL, value: mixed} $envelope */
		if( $this->isExpiredAt( $envelope['expires'] ) )
			return [FALSE, NULL];
		return [TRUE, $envelope['value']];
	}

	/**
	 *	Removes expired envelopes from a map of stored envelopes.
	 *	@access		protected
	 *	@param		array		$data		Map of keys and stored envelopes
	 *	@return		array
	 */
	protected function removeExpired( array $data ): array
	{
		return array_filter( $data, function( mixed $envelope ): bool{
			return !$this->isEnvelope( $envelope ) || !$this->isExpiredAt( $envelope['expires'] );
		} );
	}

	/**
	 *	Indicates whether a stored value is an envelope created by wrapValue.
	 *	@access		protected
	 *	@param		mixed		$envelope		Stored value
	 *	@return		bool
	 */
	protected function isEnvelope( mixed $envelope ): bool
	{
		if( !is_array( $envelope ) || 2 !== count( $envelope ) )
			return FALSE;
		if( !array_key_exists( 'expires', $envelope ) || !array_key_exists( 'value', $envelope ) )
			return FALSE;
		return NULL === $envelope['expires'] || is_int( $envelope['expires'] );
	}

	/**
	 *	Indicates whether a key or context can safely be used as (part of) a file path.
	 *	Rejects absolute paths, empty segments and the segments "." and "..".
	 *	@access		protected
	 *	@param		string		$path		Key or context to check
	 *	@return		bool
	 */
	protected function isSafePath( string $path ): bool
	{
		$path	= str_replace( '\\', '/', rtrim( $path, '/' ) );
		if( '' === $path || str_starts_with( $path, '/' ) || str_contains( $path, "\0" ) )
			return FALSE;
		foreach( explode( '/', $path ) as $segment )
			if( in_array( $segment, ['', '.', '..'], TRUE ) )
				return FALSE;
		return TRUE;
	}

	/**
	 *	Decodes encoded value by applying set encoder.
	 *	@access		protected
	 *	@param		string		$value		Encoded value
	 *	@return		mixed		Decoded value
	 */
	protected function decodeValue( string $value ): mixed
	{
		if( NULL !== $this->encoder ){
			/** @var Callable $callable */
			$callable	= [$this->encoder, 'decode'];
			$value		= call_user_func_array( $callable, [$value] );
		}
		return $value;
	}

	/**
	 *	Decodes value without warnings or exceptions, e.g. for corrupt or foreign content.
	 *	Returns NULL, if decoding failed. Use this for envelopes, only, where NULL is not a valid result.
	 *	@access		protected
	 *	@param		string		$value		Encoded value
	 *	@return		mixed		Decoded value or NULL on failure
	 */
	protected function decodeValueOrNull( string $value ): mixed
	{
		if( '' === $value )
			return NULL;
		set_error_handler( static fn(): bool => TRUE );								//  suppress warnings of unserialize etc.
		try{
			return $this->decodeValue( $value );
		}
		catch( \Throwable ){
			return NULL;
		}
		finally{
			restore_error_handler();
		}
	}

	/**
	 *	Encodes decoded value by applying set encoder.
	 *	@access		protected
	 *	@param		mixed		$value		Decoded value
	 *	@return		string		Encoded value
	 */
	protected function encodeValue( mixed $value ): string
	{
		if( NULL !== $this->encoder ){
			/** @var Callable $callable */
			$callable	= [$this->encoder, 'encode'];
			$value		= call_user_func_array( $callable, [$value] );
		}
		return strval( $value );
	}
}
