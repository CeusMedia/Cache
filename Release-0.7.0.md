# 0.7.0

This release makes the library compliant with PSR-6 and PSR-16 and fixes many bugs in the adapters and the cache pool. It contains **breaking changes**, please read the upgrade notes below.

## Requirements

- PHP `^8.3` (was `^8.1`)
- `ceus-media/common` `~1.1.0` (was `~1.0.0`)

## Breaking changes

- **Storage format:** Existing cache entries can no longer be read and are treated as cache misses.
- **Default encoder:** Folder, IniFile, Redis, Memcache and Database now use Serial instead of JSON.
- **Keys:** `/` and `:` are no longer allowed in keys. `-` and `–` are now allowed.
- **TTL:** A TTL of zero or below removes the entry.
- **`delete()`** returns `true` for keys that do not exist.
- **`clear()`** removes all contexts if no context is set. With a context, nested contexts are kept.
- **Folder:** Context folders are prefixed with `@`.
- **Pool items:** The constructor of `CachePool\Item` has changed. After a cache miss, `get()` returns `NULL`, even after `set()`.
- **Removed:** The deprecated adapter method `remove()`. Use `delete()` instead.

## Added

- TTL support in all storing backends, per entry or as default lifetime
- `Serial::setAllowedClasses()` to restrict which classes may be unserialized, recommended for shared storages
- Atomic writes for file-based backends

## Changed

- Classes moved into the namespaces `CachePool` and `SimpleCache`. The old names still work as deprecated aliases.
- Memcache: `clear()` no longer flushes the whole server.
- Session: `clear()` only removes entries written by this library.

## Fixed

- PSR-6 pool: Expiration of items and `saveDeferred()` / `commit()` now work, and `getItems()` returns items instead of plain values.
- `getMultiple()` returns the default value for missing keys in all backends.
- Memory backend keeps value types instead of converting values to strings.
- File locks are based on `flock()`, so parallel processes no longer lose updates and stale locks cannot occur.
- Support check of the Msgpack encoder

## Upgrading

See [Upgrading from 0.6.x](https://github.com/CeusMedia/Cache/blob/0.7.0/README.md#upgrading-from-06x) for details and the list of moved classes. Database users should also compare their table with the [recommended schema](https://github.com/CeusMedia/Cache/blob/0.7.0/README.md#backends).

**Full Changelog**: https://github.com/CeusMedia/Cache/compare/0.6.1...0.7.0
