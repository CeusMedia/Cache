# Ceus Media Cache

A caching library for PHP, implementing both PSR-6 and PSR-16.

- [PSR-6: Cache Interface][psr6]
- [PSR-16: Simple Cache][psr16]


This library is a storage abstraction layer, which can be used as a cache client.

It provides <acronym title="Create, Read, Update, Delete">CRUD</acronym> access to several storage backends.

![Branch](https://img.shields.io/badge/Branch-0.7.x-blue?style=flat-square)
![Release](https://img.shields.io/badge/Release-0.7.0-blue?style=flat-square)
![PHP version](https://img.shields.io/badge/PHP-%5E8.3-blue?style=flat-square&color=777BB4)
![PHPStan level](https://img.shields.io/badge/PHPStan_level-8+strict-darkgreen?style=flat-square)
[![Monthly downloads](https://img.shields.io/packagist/dt/ceus-media/cache.svg?style=flat-square)](https://packagist.org/packages/ceus-media/cache)
[![Package version](https://img.shields.io/packagist/v/ceus-media/cache.svg?style=flat-square)](https://packagist.org/packages/ceus-media/cache)
[![License](https://img.shields.io/packagist/l/ceus-media/cache.svg?style=flat-square)](https://packagist.org/packages/ceus-media/cache)

## About

This library is a storage abstraction layer, which can be used as a cache client.

It provides <acronym title="Create, Read, Update, Delete">CRUD</acronym> access to several storage backends.

### Backends

You can use this layer to store and read information using these backends:

| Backend          | Storage                                                         | Resource                                         | Default encoder |
|------------------|-----------------------------------------------------------------|--------------------------------------------------|-----------------|
| **Database**     | any database supported by PDO                                   | `[PDO $connection, string $tableName]`           | Serial          |
| **Folder**       | one local file per key                                          | path of folder                                   | Serial          |
| **IniFile**      | pairs within an <acronym title="aka property or config file">INI file</acronym> | path of file                     | Serial          |
| **JsonFile**     | pairs within a <acronym title="JavaScript Object Notation">JSON</acronym> file | path of file                      | JSON            |
| **Memcache**     | local or remote Memcache server                                 | `host:port` (default: `localhost:11211`)         | Serial          |
| **Memory**       | local memory, not persistent                                    | -                                                | Noop            |
| **Noop**         | dummy cache without any function, fallback if no other cache backend is available, yet | -                         | Noop            |
| **Redis**        | local or remote Redis server                                    | `host:port`, `scheme://user:pass@host:port` or path of socket (default: `localhost:6379`) | Serial |
| **SerialFile**   | pairs within a local PHP serial file                            | path of file                                     | Serial          |
| **SerialFolder** | PHP serial files within a local folder                          | path of folder                                   | Serial          |
| **Session**      | HTTP session                                                    | `partition@sessionName` or session object        | Serial          |

Notes on some backends:

- **Database** needs a table like this (MySQL syntax):
  ```sql
  CREATE TABLE cache (
  	context VARBINARY(100) NOT NULL DEFAULT '',
  	hash VARBINARY(250) NOT NULL,
  	value LONGBLOB,
  	timestamp INT UNSIGNED NOT NULL,
  	expiration INT UNSIGNED NOT NULL DEFAULT 0,
  	PRIMARY KEY (context, hash)
  );
  ```
  Use binary columns: keys are case-sensitive (a case-insensitive collation would merge `A` and `a`), and serialized values may contain any bytes.
  The primary key prevents duplicate rows, if several processes write the same new key at the same time.
- **IniFile, JsonFile, SerialFile** store all pairs in one file. Changes are done under a file lock and written atomically, so parallel processes will not lose updates. A lock file (`<file>.lock`) is kept next to the cache file.
- **Memcache** clears by switching to a new namespace version (of the context, or a global one without context), instead of flushing the whole server. Old entries are evicted by Memcache later. Keys (including context and namespace) are limited to 250 bytes, contexts must not contain whitespace. Listing keys (`index()`) uses `lru_crawler metadump` (memcached 1.4.31+); on older servers it falls back to `stats cachedump`, which may miss recently written keys.
- **Redis** flushes the whole selected Redis database on `clear()` without context, since keys of the cache cannot be told apart from other keys. Use a Redis database of its own for the cache: append `@<number>` to the context to select a database, like `myContext@2`. With a context, only keys of this context are removed.
- **Session** only removes entries written by this library on `clear()`, even without context. Other data of the session (like a login) is kept.
- **JsonFile** stores values serialized (and base64 encoded, so any bytes are supported) within the JSON structure. Restrictions set by `Serial::setAllowedClasses()` apply.


## Installation
This library is available as composer package:
```
composer require ceus-media/cache
```

Of cource, you will need to use composer autoloader:
```
<?php
require_once 'vendor/autoload.php';
```

## Usage

### PSR-16 - Simple cache

#### Create cache
```
use CeusMedia\Cache\SimpleCache\Factory as CacheFactory;

$cache	= CacheFactory::createStorage( 'Folder', __DIR__.'/cache' );
```
This would create a new folder <code>cache</code> in the current working directory, if allowed.

The factory takes some more optional arguments:
```
$cache	= CacheFactory::createStorage(
	'Folder',					//  backend
	__DIR__.'/cache',			//  resource of backend
	'myContext',				//  context, see below
	3600,						//  default lifetime of new entries in seconds, 0 = unlimited
	['key1' => 'value1']		//  data to store immediately
);
```

#### Write to cache

```
$cache->set( 'aRandomDigit', rand( 0, 9 ) );
```

Within the folder there would be file <code>aRandomDigit</code>, holding the encoded digit between 0 and 9, together with its expiration time.

You can set a lifetime (TTL) for each entry, in seconds or as date interval:
```
$cache->set( 'shortLived', 'value', 60 );
$cache->set( 'longLived', 'value', new DateInterval( 'P1D' ) );
```
Without a TTL, the default lifetime of the cache is used (see factory or `setExpiration()`), which is unlimited by default.
A TTL of zero or below removes the entry, as defined by PSR-16.

#### Reading from cache

You can later read this information, again:
```
$digit = $cache->get( 'aRandomDigit' );
if( NULL !== $digit ){
	//  cache hit
} else {
	//  cache miss
}
```
As you can see, the result is <code>NULL</code>, if the requested information is not cached (cache miss).
Since <code>NULL</code> can also be a cached value, you can give another default value:
```
$digit = $cache->get( 'aRandomDigit', 'notCached' );
```

You can check if an information is cached:
```
if( $cache->has( 'aRandomDigit' ) ){
	//  cache hit
} else {
	//  cache miss
}
```

#### Multiple entries
```
$cache->setMultiple( ['key1' => 'value1', 'key2' => 'value2'], 3600 );
$values	= $cache->getMultiple( ['key1', 'key2', 'key3'], 'default' );
// ['key1' => 'value1', 'key2' => 'value2', 'key3' => 'default']
$cache->deleteMultiple( ['key1', 'key2'] );
```
Any iterable can be given, like arrays or generators.

#### Keys

Keys may contain letters, digits and the characters `_`, `.`, `-`, `–`, `[` and `]`.
The characters `{}()/\@:` are reserved by PSR-16 and not allowed.
Invalid keys will lead to a `CeusMedia\Cache\SimpleCache\InvalidArgumentException`, which implements `Psr\SimpleCache\InvalidArgumentException`.

#### Contexts

A context separates entries within the same backend, like a namespace:
```
$cache->setContext( 'users' );
$cache->set( 'count', 42 );				//  stored separately from other contexts
$cache->clear();						//  removes entries of context "users", only
$cache->setContext( NULL );				//  back to entries without context
$cache->clear();						//  removes all entries of all contexts
```
Use `index()` to list the keys of the current context.

`clear()` works the same way for all backends:
- **with context:** removes the entries of this context – but not of nested contexts (like `users:admins`, or `users/admins` for the Folder backend)
- **without context:** removes all entries of all contexts (see notes on Redis and Session above)

`delete()` returns `true`, if the key was removed or did not exist, and `false` on errors, only (PSR-16).

#### Encoders

Values are encoded before stored. Each backend has a default encoder (see table above), which can be changed, if the backend supports it:
```
use CeusMedia\Cache\Encoder\JSON as JsonEncoder;

$cache->setEncoder( JsonEncoder::class );
```

| Encoder  | Keeps types and objects | Needs PHP extension |
|----------|-------------------------|---------------------|
| Serial   | yes                     | -                   |
| Igbinary | yes                     | igbinary            |
| Msgpack  | mostly                  | msgpack             |
| JSON     | no (objects become arrays, floats like 1.0 become integers) | - |
| Noop     | values stored as they are (Memory only) | -   |

Setting an encoder, which needs a missing PHP extension, throws a `CeusMedia\Cache\Encoder\SupportException`.

**Security:** Decoding serialized data can create objects of any class.
If the storage can be written by others (like a shared Redis, Memcache or database), restrict the allowed classes:
```
use CeusMedia\Cache\Encoder\Serial as SerialEncoder;

SerialEncoder::setAllowedClasses( [MyValueObject::class] );		//  or FALSE for no objects at all
```

### PSR-6 - Cache Pool

As defined in [PHP-Fig][phpfig]s [PSR-6][psr6] there is a cache pool with items.

#### Create cache
```
use CeusMedia\Cache\CachePool\Factory as CachePoolFactory;

$pool	= CachePoolFactory::createPool( 'Folder', __DIR__.'/cache' );
```
This would create a new folder <code>cache</code> in the current working directory, if allowed.

#### Write to cache
```
// get an existing or empty item
$item	= $pool->getItem( 'datetime' );

// set the new (or first) value
$item->set( date( DATE_ATOM ) );

// persist item in pool
$pool->save( $item );
```

Within the folder there would be file <code>datetime</code>, holding the encoded timestamp.

Items can expire:
```
$item->expiresAfter( 3600 );								//  in seconds or as DateInterval
$item->expiresAt( new DateTimeImmutable( 'tomorrow' ) );
```

Items can be saved deferred. They are persisted on `commit()` or when the pool is destroyed:
```
$pool->saveDeferred( $item1 );
$pool->saveDeferred( $item2 );
$pool->commit();
```

#### Reading from cache

You can later read this information, again:
```
$item	= $pool->getItem( 'datetime' );
if( $item->isHit() ){
	$date	= $item->get();
	// ...
} else {
	// ...
}
```
Please note: As defined by PSR-6, `get()` of an item, which was not found (cache miss), returns <code>NULL</code> – even after `set()`.
Get the item from the pool again after saving it, to read its value.


## Upgrading from 0.6.x

Version 0.7 fixes many bugs and makes the library compliant to PSR-6 and PSR-16. This leads to some breaking changes:

- **Storage format:** Values are stored together with their expiration time, keys of contexts are separated by a colon. Existing cache entries are not readable anymore and will be cache misses. Just let the cache be filled again.
- **Default encoder:** Folder, IniFile, Redis, Memcache and Database use the Serial encoder instead of JSON, now. Call `setEncoder( JSON::class )` to keep JSON.
- **Keys:** The characters `/` and `:` are not allowed in keys anymore (PSR-16). Keys like `sub/folder/key` of the Folder backend are not supported anymore.
- **TTL:** The TTL given on `set()` is supported by all backends, now. A TTL of zero or below removes the entry.
- **delete() and clear():** `delete()` returns `true` for keys not existing. `clear()` without context removes all contexts, with context it keeps nested contexts. On Redis, `clear()` without context flushes the selected database.
- **Folder backend:** Context folders are prefixed by `@` (e.g. `@users`), so they cannot collide with keys.
- **Classes moved:** Classes have been moved into the namespaces `CachePool` and `SimpleCache`. The old class names still work as deprecated aliases.

  | Old class                                | New class                                         |
  |------------------------------------------|---------------------------------------------------|
  | `CeusMedia\Cache\CachePoolException`               | `CeusMedia\Cache\CachePool\Exception`                  |
  | `CeusMedia\Cache\CachePoolFactory`                 | `CeusMedia\Cache\CachePool\Factory`                    |
  | `CeusMedia\Cache\CachePoolInvalidArgumentException` | `CeusMedia\Cache\CachePool\InvalidArgumentException`  |
  | `CeusMedia\Cache\CachePoolItem`                    | `CeusMedia\Cache\CachePool\Item`                       |
  | `CeusMedia\Cache\SimpleCacheException`             | `CeusMedia\Cache\SimpleCache\Exception`                |
  | `CeusMedia\Cache\SimpleCacheFactory`               | `CeusMedia\Cache\SimpleCache\Factory`                  |
  | `CeusMedia\Cache\SimpleCacheInvalidArgumentException` | `CeusMedia\Cache\SimpleCache\InvalidArgumentException` |

- **Removed:** The deprecated method `remove()` of all backends (use `delete()`) and the constructor declaration within `SimpleCacheInterface`.
- **Pool items:** `CachePool\Item` is created by the pool. Its constructor changed to `( string $key, mixed $value = NULL, bool $isHit = FALSE )`.


## History

### Past
In the past, this library was called *Ceus Media Modules: Storage Engine Abstraction*, in short *CMM_SEA*.

We used it for caching, mostly.

During migration via different <acronym title="Version Control System">VCS</acronym>s and due to corporate wide product renaming, it became *CeusMedia/Cache* on GitHub.

Since a migration to implement [PHP-Fig][phpfig]s cache releated PSRs, there are now two ways to use this library.

Slow storages have been removed to keep an eye on performance.

#### Ideas

**Connector Factory**

Replace the current resource strings, used on connecting a cache backend, by connector objects.
For each backend there will be a connector class.
A factory will ease the creation of these connectors.

**Layered Caches**

A cache client instance can have several backends, which are used in a defined order.
This way, a slow cache backend (like a database or file based cache) can be wrapped by a faster cache backend (like a local memcache server).
There are many interesting use cases.

**Flattening Strategy**

Since some cache backends cannot store structured data, a flattening strategy is needed.
This is partly solved by selectable encoders, already.
Next step could be to let encoders be configured as objects, instead of static classes.

**Cache Manager**

Several cache client instances can be registered on a cache manager, which is a single resource for larger projects, like an application framework.
During actions within the framework, the developer can select between several caches for different purposes.

**More backends**

- No-SQL databases: MongoDB, CouchDB

**Custom backends**

Allow to register own cache backends.

----

[phpfig]: https://www.php-fig.org
[psr6]: https://www.php-fig.org/psr/psr-6/
[psr16]: https://www.php-fig.org/psr/psr-16/
