# Changelog

All notable changes to `pipe/sql`.

## Unreleased (planned 0.2.0)

### Breaking
- `$connection`, `$stmt` and `$lastResult` are no longer public; use `pdo()`, `statement()`, `lastResult()`.
- `connect()` defaults to `utf8mb4` (was `utf8`, i.e. utf8mb3) and disables emulated prepares for MySQL.
- `first()` and `one()` return `null` instead of `false` when there is no row.
- `lastInsertId()` returns a string (PDO's native type).
- Fetching before any query throws `LogicException` instead of a PHP `Error`.

### Added
- `configure(string $dsn, ...)` for any PDO driver with a lazy connection; `pdo()`, `connected()`.
- Transactions: `begin()`, `commit()`, `rollBack()`, `inTransaction()`, `transaction(callable)`.
- `rowCount()`, `statement()`.

### Security
- Passwords are `#[\SensitiveParameter]` (not in stack traces) and `var_dump()` hides connection details.

### Tests
- SQLite tests run everywhere; MySQL tests are skipped when no server is reachable and read `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`.

### Maintenance
- Requires PHP 8.2 or newer (`require.php` is now declared). Tested on PHP 8.2, 8.3, 8.4 and 8.5.
- Tests run on Pest 3 / PHPUnit 11 and fail on warnings, notices and deprecations; GitHub Actions CI added.
- README documents the full public API.
