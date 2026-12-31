# 0.8.0

This release raises the platform requirements to PHP 8.5. The public API, behavior and storage format are unchanged from 0.7.0.

## Requirements

- PHP `^8.5` (was `^8.3`)
- `ceus-media/common` `~1.2.0` (was `~1.1.0`)

If you need PHP 8.3 or 8.4, stay on 0.7.

## Changes

- Adapt file-based adapters to `ceus-media/common` 1.2
- Run PHPStan against PHP 8.5
- Fix a PHP 8.5 deprecation in the PSR-16 compliance test
- Repair API documentation generation (`composer dev:doc`, `make dev-doc`)

## Upgrading

- **From 0.7:** Update PHP and `ceus-media/common`. No code changes are needed for this library, and existing cache entries stay readable.
- **From 0.6 or older:** Version 0.7 contains breaking changes, including a new storage format, a new default encoder and stricter key rules. Please read [Upgrading from 0.6.x](https://github.com/CeusMedia/Cache/blob/0.8.0/README.md#upgrading-from-06x) first.

**Full Changelog**: https://github.com/CeusMedia/Cache/compare/0.7.0...0.8.0
