<?php /** @noinspection PhpMultipleClassDeclarationsInspection */
/** @noinspection SqlNoDataSourceInspection */
/** @noinspection PhpComposerExtensionStubsInspection */
declare(strict_types=1);

/**
 *	Storage implementation using a database table via a PDO connection.
 *	Supports context. Does not support expiration, yet.
 *	@category		Library
 *	@package		CeusMedia_Cache_Adapter
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 */
namespace CeusMedia\Cache\Adapter;

use CeusMedia\Cache\Encoder\Igbinary as IgbinaryEncoder;
use CeusMedia\Cache\Encoder\JSON as JsonEncoder;
use CeusMedia\Cache\Encoder\Msgpack as MsgpackEncoder;
use CeusMedia\Cache\Encoder\Serial as SerialEncoder;
use CeusMedia\Cache\SimpleCache\Exception as SimpleCacheException;
use CeusMedia\Cache\SimpleCacheInterface;
use CeusMedia\Cache\SimpleCache\InvalidArgumentException as SimpleCacheInvalidArgumentException;
use DateInterval;
use InvalidArgumentException;
use PDO;
use PDOException;

/**
 *	Storage implementation using a database table via a PDO connection.
 *	Supports context. Does not support expiration, yet.
 *	@category		Library
 *	@package		CeusMedia_Cache_Adapter
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@todo			implement expiration and cleanup
 */
class Database extends AbstractAdapter implements SimpleCacheInterface
{
	/**	@var	array					$enabledEncoders	List of allowed encoder classes */
	protected array $enabledEncoders	= [
		IgbinaryEncoder::class,
		JsonEncoder::class,
		MsgpackEncoder::class,
		SerialEncoder::class,
	];

	/**	@var	string|NULL				$encoder */
	protected ?string $encoder			= SerialEncoder::class;

	/** @var		string				$tableName		... */
	protected string $tableName			= 'cache';

	/**	@var	string					SQL condition for entries not expired, needs parameter :now */
	protected const SQL_NOT_EXPIRED		= '(expiration = 0 OR expiration > :now)';

	/**	@var	PDO						$resource		PDO database connection */
	protected PDO $resource;

	/**
	 *	Constructor.
	 *	@access		public
	 *	@param		array			$resource		List of PDO database connection and table name
	 *	@param		string|NULL		$context		Name of context in table
	 *	@param		integer|NULL	$expiration		Number of seconds until data sets expire
	 *	@return		void
	 */
	public function __construct( $resource, ?string $context = NULL, ?int $expiration = NULL )
	{
		$dbc	= $resource[0] ?? NULL;
		if( !( $dbc instanceof PDO ) )
			throw new InvalidArgumentException( 'No PDO database connection set' );

		$this->resource		= $dbc;
		$this->tableName	= $resource[1] ?? '';
		if( '' === trim( $this->tableName ) )
			throw new InvalidArgumentException( 'No table name set' );
		if( $context !== NULL )
			$this->setContext( $context );
		if( $expiration !== NULL )
			$this->setExpiration( $expiration );
	}

	/**
	 *	Wipes clean the cache's keys of current context, or of all contexts, if no context is set.
	 *	Entries of nested contexts are not removed, if a context is set.
	 *
	 *	@access		public
	 *	@return		bool		True on success and false on failure.
	 */
	public function clear(): bool
	{
		try{
			if( NULL !== $this->context && '' !== $this->context ){
				/** @noinspection SqlResolve */
				$query		= sprintf( 'DELETE FROM %s WHERE context=:context', $this->tableName );
				return $this->resource->prepare( $query )->execute( ['context' => $this->context] );
			}
			/** @noinspection SqlResolve */
			/** @noinspection SqlWithoutWhere */
			$query	= sprintf( 'DELETE FROM %s', $this->tableName );
			return $this->resource->prepare( $query )->execute();
		}
		catch( PDOException $e ){
			throw new SimpleCacheException( 'Clearing cache failed', 0, $e );
		}
	}

	/**
	 *	Delete an item from the cache by its unique key.
	 *
	 *	@access		public
	 *	@param		string		$key		The unique cache key of the item to delete.
	 *	@return		boolean		True if the item was successfully removed (or was not existing). False if there was an error.
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value.
	 */
	public function delete( string $key ): bool
	{
		$this->checkKey( $key );
		/** @noinspection SqlResolve */
		$query	= sprintf( 'DELETE FROM %s WHERE context=:context AND hash=:hash', $this->tableName );
		try{
			return $this->resource->prepare( $query )->execute( [
				'context'	=> $this->context ?? '',
				'hash'		=> $key,
			] );
		}
		catch( PDOException $e ){
			throw new SimpleCacheException( 'Deleting data failed', 0, $e );
		}
	}

	/**
	 *	Not implemented, yet.
	 *	Originally: Deletes multiple cache items in a single operation.
	 *
	 *	@param		iterable	$keys		A list of string-based keys to be deleted.
	 *	@return		boolean		True if the items were successfully removed. False if there was an error.
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value.
	 */
	public function deleteMultiple( iterable $keys ): bool
	{
		$keys	= $this->normalizeKeys( $keys );
		if( 0 === count( $keys ) )
			return TRUE;
		/** @noinspection SqlResolve */
		$query	= sprintf( 'DELETE FROM %s WHERE context=? AND hash IN (%s)',
			$this->tableName,
			join( ',', array_fill( 0, count( $keys ), '?' ) )
		);
		try{
			$statement	= $this->resource->prepare( $query );
			return $statement->execute( array_merge( [$this->context ?? ''], $keys ) );
		}
		catch( PDOException $e ){
			throw new SimpleCacheException( 'Deleting data failed', 0, $e );
		}
	}

	/**
	 *	Deprecated alias of clear.
	 *	@access		public
	 *	@return		static
	 *	@deprecated	use clear instead
	 *	@codeCoverageIgnore
	 */
	public function flush(): static
	{
		$this->clear();
		return $this;
	}

	/**
	 *	Fetches a value from the cache.
	 *
	 *	@access		public
	 *	@param		string		$key		The unique key of this item in the cache.
	 *	@param		mixed		$default	Default value to return if the key does not exist.
	 *	@return		mixed		The value of the item from the cache, or $default in case of cache miss.
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value.
	 *	@throws		SimpleCacheException				if reading data failed
	 */
	public function get( string $key, mixed $default = NULL ): mixed
	{
		$this->checkKey( $key );
		/** @noinspection SqlResolve */
		$query		= 'SELECT value FROM '.$this->tableName.' WHERE context=:context AND hash=:hash AND '.self::SQL_NOT_EXPIRED.' ORDER BY timestamp DESC LIMIT 1';
		try{
			$statement	= $this->resource->prepare( $query );
			$statement->execute( [
				'context'	=> $this->context ?? '',
				'hash'		=> $key,
				'now'		=> time(),
			] );
			$data	= $statement->fetch( PDO::FETCH_OBJ );										//  fetch row object
			if( FALSE !== $data )																		//  no row found
				return $this->decodeValue( $data->value );													//  return value
		}
		catch( PDOException ){
			throw new SimpleCacheException( 'Table "'.$this->tableName.'" not found or invalid' );		//  inform about invalid table
		}
		return $default;																		//  quit with empty result
	}

	/**
	 * 	Determines whether an item is present in the cache.
	 *
	 *	NOTE: It is recommended that has() is only to be used for cache warming type purposes
	 *	and not to be used within your live applications operations for get/set, as this method
	 *	is subject to a race condition where your has() will return true and immediately after,
	 *	another script can remove it, making the state of your app out of date.
	 *
	 *	@access		public
	 *	@param		string		$key		The cache item key.
	 *	@return		boolean
	 *	@throws		SimpleCacheInvalidArgumentException		if the $key string is not a legal value.
	 *	@throws		SimpleCacheException					if reading data failed
	 */
	public function has( string $key ): bool
	{
		$this->checkKey( $key );
		/** @noinspection SqlResolve */
		$query		= 'SELECT COUNT(*) FROM %s WHERE context=:context AND hash=:hash AND '.self::SQL_NOT_EXPIRED;
		try{
			$statement	= $this->resource->prepare( sprintf( $query, $this->tableName ) );
			$statement->execute( [
				'context'	=> $this->context ?? '',
				'hash'		=> $key,
				'now'		=> time(),
			] );
			return 0 < (int) $statement->fetchColumn();
		}
		catch( PDOException ){
			throw new SimpleCacheException( 'Table "'.$this->tableName.'" not found or invalid' );		//  inform about invalid table
		}
	}

	/**
	 *	Returns a list of all data pair keys.
	 *	@access		public
	 *	@return		array
	 *	@throws		SimpleCacheException					if reading data failed
	 */
	public function index(): array
	{
		/** @noinspection SqlResolve */
		$query		= 'SELECT hash FROM %s WHERE context=:context AND '.self::SQL_NOT_EXPIRED;
		$parameters	= ['context' => $this->context ?? '', 'now' => time()];
		try{
			$list		= [];
			$statement	= $this->resource->prepare( sprintf( $query, $this->tableName ) );
			$statement->execute( $parameters );
			foreach( $statement->fetchAll( PDO::FETCH_OBJ ) as $row )
				$list[]	= $row->hash;
			return $list;
		}
		catch( PDOException $e ){
			throw new SimpleCacheException( 'Table "'.$this->tableName.'" not found or invalid', 0, $e );
		}
	}

	/**
	 *	Persists data in the cache, uniquely referenced by a key with an optional expiration TTL time.
	 *
	 *	@access		public
	 *	@param		string					$key		The key of the item to store.
	 *	@param		mixed					$value		The value of the item to store. Must be serializable.
	 *	@param		DateInterval|int|NULL	$ttl		Optional. The TTL value of this item. If no value is sent and
	 *													the driver supports TTL then the library may set a default value
	 *													for it or let the driver take care of that.
	 *	@return		boolean		True on success and false on failure.
	 *	@throws		SimpleCacheInvalidArgumentException	if the $key string is not a legal value.
	 *	@throws		SimpleCacheException				if writing data failed
	 */
	public function set( string $key, mixed $value, DateInterval|int|null $ttl = NULL ): bool
	{
		$this->checkKey( $key );
		if( is_resource( $value ) )
			throw new SimpleCacheInvalidArgumentException( 'Value must not be a resource' );

		$expiresAt	= $this->getExpiresAt( $ttl );
		if( $this->isExpiredAt( $expiresAt ) ){
			$this->delete( $key );
			return TRUE;
		}
		$parameters	= [
			'context'		=> $this->context ?? '',
			'hash'			=> $key,
			'value'			=> $this->encodeValue( $value ),
			'timestamp'		=> time(),
			'expiration'	=> $expiresAt ?? 0,													//  0 = never expires
		];
		/** @noinspection SqlResolve */
		$update	= sprintf( 'UPDATE %s SET value=:value, timestamp=:timestamp, expiration=:expiration WHERE context=:context AND hash=:hash', $this->tableName );
		/** @noinspection SqlResolve */
		$insert	= sprintf( 'INSERT INTO %s (context, hash, value, timestamp, expiration) VALUES (:context, :hash, :value, :timestamp, :expiration)', $this->tableName );
		try{
			//  update existing row first, insert otherwise - no check before, to avoid race conditions
			$statement	= $this->resource->prepare( $update );
			$statement->execute( $parameters );
			if( 0 < $statement->rowCount() )
				return TRUE;
			try{
				return $this->resource->prepare( $insert )->execute( $parameters );
			}
			catch( PDOException ){
				//  row has been inserted meanwhile by another process (or MySQL reported no changed rows): update again
				return $this->resource->prepare( $update )->execute( $parameters );
			}
		}
		catch( PDOException $e ){
			throw new SimpleCacheException( 'Writing data to database failed', 0, $e );
		}
	}

	/**
	 *	Not implemented, yet.
	 *	Originally: Persists a set of key => value pairs in the cache, with an optional TTL.
	 *
	 *	@param		iterable				$values		A list of key => value pairs for a multiple-set operation.
	 *	@param		DateInterval|int|NULL	$ttl		Optional. The TTL value of this item. If no value is sent and
	 *													the driver supports TTL then the library may set a default value
	 *													for it or let the driver take care of that.
	 *	@return		bool		True on success and false on failure.
	 *	@throws		SimpleCacheInvalidArgumentException		if any of the $values are not a legal value.
	 *	@throws		SimpleCacheException				if writing data failed
	 */
	public function setMultiple( iterable $values, DateInterval|int|null $ttl = NULL ): bool
	{
		$result	= TRUE;
		foreach( $this->normalizeValues( $values ) as $key => $value )
			$result	= $this->set( (string) $key, $value, $ttl ) && $result;
		return $result;
	}

}
