# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- `tdd:test` records statuses from Pest's JUnit report again: test cases are matched to their draft by file, then Pest class, then name (Pest's `it ` prefix included), and `<failure>`, `<error>` and `<skipped>` give `failed`, `error` and `skipped`. A draft takes the worst status of its tests. The console output is only read when Pest writes no report, and a test name shared by several drafts no longer gives the result to the wrong one (#54).

## [v1.8.0] - 2026-12-15

### Added

- `tdd:list --status=` filters by recorded status (comma separated, `unknown` for tests without status); an invalid value fails with the list of valid ones (#41).
- `tdd:list --reference=` filters by reference, case-insensitive partial match (#41).
- `--json` option on `tdd:list` and `tdd:test`: a single JSON document on stdout, `{"error": "..."}` with exit code 1 on error (#42).

## [v1.7.0] - 2026-12-02

### Security

- Draft names are sanitised (letters, digits and `_` only) and escaped in generated files.
- `--path`, `--file` and `--new-file` refuse absolute paths and `..`.
- `tdd:promote` requires a full reference, compared to the `Reference:` header.

### Upgrade notes

- A `/` in a draft name no longer creates a subdirectory: use `--path`.

## [v1.4.0] - 2026-10-08

### Changed

- **Minimum PHP version is now 8.4**: PHP 8.3 is no longer supported (#36)
- CI test matrix now runs PHP 8.4 and 8.5 (#36)
- Applied Rector suggestions: removed redundant `ReflectionMethod::setAccessible()` / `ReflectionProperty::setAccessible()` calls in tests (no-op since PHP 8.1), added `array` type hints on filter closures in `ListCommand`, and used `??=` when initialising a test entry in `StatusTracker`.
- GitHub Actions: `actions/checkout` bumped to v5 and `softprops/action-gh-release` to v2.

### Removed

- Unused `doctrine/dbal` development dependency.

## [v1.3.0] - 2026-09-17

### Added

- Laravel 13 support (`illuminate/support` and `illuminate/contracts` now accept `^12.0|^13.0`).
- Pest 4 support: `pestphp/pest` `^3.8|^4.0` and `pestphp/pest-plugin-laravel` `^3.2|^4.0`.
- CI test matrix now covers PHP 8.3 and 8.4 against Laravel 12 and 13 (Testbench 10 / 11), with `prefer-lowest` and `prefer-stable`.

### Changed

- PHP 8.3 is the minimum supported version.
- Development dependencies updated: `orchestra/testbench` `^10.0|^11.0`, Larastan 3, PHPStan 2, Rector 2, Pint 1.
- Release workflow now runs against Laravel 13 / Testbench 11.
- README badges and requirements updated for Laravel 12 / 13 and Pest 3 / 4.

### Fixed

- `tddraft:test` output callback now declares its parameter types, removing a redundant `is_string()` check flagged by PHPStan with recent `symfony/process` releases.

## [v1.2.0] - 2025-07-27

- Previous release. See the [GitHub releases](https://github.com/Grazulex/laravel-tddraft/releases) for details.

[v1.4.0]: https://github.com/Grazulex/laravel-tddraft/compare/v1.3.0...v1.4.0
[v1.3.0]: https://github.com/Grazulex/laravel-tddraft/compare/v1.2.0...v1.3.0
[v1.2.0]: https://github.com/Grazulex/laravel-tddraft/releases/tag/v1.2.0
