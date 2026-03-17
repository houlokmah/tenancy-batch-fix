# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-03-17

### Added

- Initial release
- Service provider that rebinds `BatchRepository` and `DatabaseBatchRepository` as non-singletons
- `TenancyBootstrapped` event listener to clear stale singleton after tenant switch
- `Queue::before()` safety net for central-connection jobs
- Optional configuration for custom batch table and database connection
- Laravel 10, 11, and 12 support
- stancl/tenancy v3 support
