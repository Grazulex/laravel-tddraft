# Laravel TDDraft

<img src="new_logo.png" alt="Laravel TDDraft" width="200">

> [!TIP]
> **What Laravel TDDraft does for you** — Practice real Test-Driven Development without breaking the team build: write red draft tests in an isolated suite, promote them to the real test suite once they pass, and track their status along the way.
>
> **This package is free and maintained on my own time.** If it saves you hours, a small contribution helps me keep it going:
> [💖 GitHub Sponsors](https://github.com/sponsors/Grazulex) · [☕ Buy Me a Coffee](https://buymeacoffee.com/grazulex) · [PayPal](https://paypal.me/strauven)

A Laravel package that enables safe Test-Driven Development with isolated draft testing, unique reference tracking, and powerful filtering options for professional TDD workflows.

[![Latest Version](https://img.shields.io/packagist/v/grazulex/laravel-tddraft.svg?style=flat-square)](https://packagist.org/packages/grazulex/laravel-tddraft)
[![Total Downloads](https://img.shields.io/packagist/dt/grazulex/laravel-tddraft.svg?style=flat-square)](https://packagist.org/packages/grazulex/laravel-tddraft)
[![License](https://img.shields.io/github/license/grazulex/laravel-tddraft.svg?style=flat-square)](https://github.com/Grazulex/laravel-tddraft/blob/main/LICENSE.md)
[![PHP Version](https://img.shields.io/packagist/php-v/grazulex/laravel-tddraft.svg?style=flat-square)](https://php.net/)
[![Laravel Version](https://img.shields.io/badge/laravel-12.x%20%7C%2013.x-ff2d20?style=flat-square&logo=laravel)](https://laravel.com/)
[![Tests](https://img.shields.io/github/actions/workflow/status/grazulex/laravel-tddraft/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/Grazulex/laravel-tddraft/actions)
[![Code Style](https://img.shields.io/badge/code%20style-pint-000000?style=flat-square&logo=laravel)](https://github.com/laravel/pint)

## 📖 Table of Contents

- [Overview](#overview)
- [✨ Features](#-features)
- [📦 Installation](#-installation)
- [🚀 Quick Start](#-quick-start)
- [🔧 Five-Command TDD Workflow](#-five-command-tdd-workflow)
- [🔍 Filter and Group Options](#-filter-and-group-options)
- [📚 Documentation](#-documentation)
- [💡 Examples](#-examples)
- [🧪 Testing](#-testing)
- [🔧 Requirements](#-requirements)
- [🤝 Contributing](#-contributing)
- [🔒 Security](#-security)
- [📄 License](#-license)

## Overview

Laravel TDDraft enables true Test-Driven Development in Laravel applications by providing a separate, isolated testing environment where you can practice the Red-Green-Refactor cycle without affecting your CI pipeline or breaking team builds.

**The key innovation is the five-command workflow that separates experimental draft tests from production tests, with powerful filtering and status tracking to manage your TDD process professionally.**

## 🏗️ Test Architecture & Isolation

Laravel TDDraft creates a **completely separate testing environment** that doesn't interfere with your existing test suite:

```
tests/
├── Feature/           # 🟢 Your production CI tests (unchanged)
├── Unit/             # 🟢 Your production CI tests (unchanged)  
└── TDDraft/          # 🔵 Isolated draft tests (new - never affects CI)
    ├── Feature/      # Draft feature tests
    ├── Unit/         # Draft unit tests
    └── .status.json  # Status tracking (auto-generated)
```

### Key Architectural Benefits:

- **🚫 Zero CI Interference**: TDDraft tests in `tests/TDDraft/` are **completely excluded** from your main test suites
- **🔄 Independent Operation**: Your existing `tests/Unit/` and `tests/Feature/` continue working exactly as before
- **📋 Separate Test Suites**: PHPUnit/Pest configuration keeps TDDraft isolated via test suite definitions
- **⚡ Parallel Development**: Teams can practice TDD in the draft environment while CI runs production tests

### How Isolation Works:

**Standard PHPUnit/Pest Configuration:**
```xml
<testsuites>
    <testsuite name="Unit">
        <directory suffix="Test.php">tests/Unit</directory>      <!-- Production tests -->
    </testsuite>
    <testsuite name="Feature">
        <directory suffix="Test.php">tests/Feature</directory>   <!-- Production tests -->
    </testsuite>
    <!-- tests/TDDraft/ is intentionally NOT included -->
</testsuites>
```

**TDDraft Tests Run Separately:**
```bash
# Your CI pipeline (unchanged)
pest                          # Runs only tests/Unit + tests/Feature
phpunit                       # Runs only tests/Unit + tests/Feature

# TDDraft workflow (isolated)
php artisan tdd:test         # Runs only tests/TDDraft/**
pest --testsuite=tddraft     # Alternative access to draft tests
```

This architectural separation ensures that **failing TDDraft tests never break your CI builds** while you practice the Red-Green-Refactor cycle.

### 🎯 Why Laravel TDDraft?

**TDD is hard to practice in real projects because:**
- Writing failing tests breaks CI builds and affects the team
- Experimental tests clutter your main test suite
- There's no easy way to track test evolution during TDD cycles
- Promoting draft tests to production requires manual work

**Laravel TDDraft solves these problems with:**
- ✅ **Isolated Draft Testing** - Separate test environment that never affects CI
- ✅ **Unique Reference Tracking** - Every test gets a trackable ID for evolution monitoring
- ✅ **Powerful Filtering** - Advanced options to filter tests by type, path, status, and reference
- ✅ **Status Tracking** - Automatic monitoring of test results and history
- ✅ **Automated Promotion** - Easy graduation from draft to production tests
- ✅ **Professional Workflow** - Structured five-command process for TDD adoption

## ✨ Features

- 🏗️ **Complete Test Isolation** - `tests/TDDraft/` directory completely separate from `tests/Unit/` and `tests/Feature/` - never affects CI
- 🔖 **Unique Reference Tracking** - Every test gets a `tdd-YYYYMMDDHHMMSS-RANDOM` ID for precise tracking
- 🔍 **Advanced Filtering** - Filter tests by type, path, reference, status, and more
- 📊 **Automatic Status Tracking** - Monitor test results and history during TDD cycles
- 🎯 **Professional Test Management** - List, filter, and manage draft tests with detailed views
- 🚀 **Automated Promotion** - Graduate mature tests to CI suite with preserved audit trails
- 🔄 **True TDD Workflow** - Safe Red-Green-Refactor cycles without breaking builds
- 📋 **Group-Based Organization** - Pest groups for flexible test filtering and execution
- ⚡ **Five-Command Simplicity** - Complete TDD workflow with just five intuitive commands
- 🧪 **Zero Interference Design** - Your existing Unit/Feature tests continue working unchanged

## 📦 Installation

Install the package via Composer:

```bash
composer require grazulex/laravel-tddraft --dev
```

> **💡 Auto-Discovery**  
> The service provider will be automatically registered thanks to Laravel's package auto-discovery.

Publish configuration:

```bash
php artisan vendor:publish --tag=tddraft-config
```

## 🚀 Quick Start

### 1. Initialize TDDraft Environment

```bash
php artisan tdd:init
```

This sets up the isolated draft testing environment with PHPUnit/Pest configuration.

### 2. Create Your First Draft Test

```bash
php artisan tdd:make "User can register"
```

Creates a draft test with unique reference tracking:
```php
/**
 * TDDraft Test: User can register
 * Reference: tdd-20250727142530-Abc123
 * Type: feature
 */

it('user can register', function (): void {
    // TODO: Implement your test scenario here
    $this->fail('Not implemented yet: user can register');
})
->group('tddraft', 'feature', 'tdd-20250727142530-Abc123');
```

The new test is red by default: it fails until you write the real scenario, and its `red` status is recorded right away (shown as `🔴 Red` by `tdd:list`).

### 3. Run Draft Tests with Filtering

```bash
# Run all draft tests
php artisan tdd:test

# Filter by test name
php artisan tdd:test --filter="user registration"

# Run with coverage
php artisan tdd:test --coverage
```

### 4. Manage Tests with Advanced Filtering

```bash
# List all draft tests
php artisan tdd:list

# Filter by type
php artisan tdd:list --type=feature

# Filter by path
php artisan tdd:list --path=Auth

# Filter by status or by reference
php artisan tdd:list --status=failed,error
php artisan tdd:list --reference=tdd-20250727

# Show detailed view with status information
php artisan tdd:list --details
```

### 5. Promote Mature Tests to CI Suite

```bash
# Find reference from listing
php artisan tdd:list

# Promote specific test
php artisan tdd:promote tdd-20250727142530-Abc123
```

## 🔧 Five-Command TDD Workflow

Laravel TDDraft is built around a structured five-command workflow that enables professional TDD practice:

### 1. `tdd:init` - Setup Phase
```bash
php artisan tdd:init
```
- Creates `tests/TDDraft/` directory structure
- Configures PHPUnit/Pest for isolated draft testing
- Sets up status tracking system

### 2. `tdd:make` - Red Phase (Create Failing Tests)
```bash
php artisan tdd:make "Feature description" [options]
```
**Options:**
- `--type=feature|unit` - Specify test type (default: feature)
- `--path=Auth/Api` - Custom subdirectory path
- `--class=CustomTestName` - Custom class name

Creates draft test with unique tracking reference.

### 3. `tdd:test` - Green Phase (Run and Iterate)
```bash
php artisan tdd:test [options]
```
**Options:**
- `--filter="test name"` - Filter tests by name pattern
- `--coverage` - Generate coverage report
- `--parallel` - Run tests in parallel
- `--stop-on-failure` - Stop on first failure
- `--json` - Print only a JSON summary of the run instead of the Pest output (see [JSON Output](#json-output))

Runs draft tests with automatic status tracking. Statuses come from Pest's JUnit report: each draft gets the worst status of the tests that ran (`error`, then `failed`, then `skipped` — incomplete and todo tests are reported as skipped — then `passed`). The console output is only read, for passed and failed tests, when Pest writes no report.

### 4. `tdd:list` - Review Phase (Manage Tests)
```bash
php artisan tdd:list [options]
```
**Options:**
- `--type=feature|unit` - Filter by test type
- `--path=directory` - Filter by directory path
- `--status=failed,error` - Filter by status, several values separated by commas (`red`, `passed`, `failed`, `error`, `skipped`, `incomplete`, `promoted`, `unknown` for tests without recorded status). Any other value is refused with exit code 1
- `--reference=tdd-20250727` - Filter by reference (case-insensitive partial match)
- `--details` - Show detailed view
- `--json` - Print only the (filtered) list as JSON (see [JSON Output](#json-output))

View and filter all draft tests with their current status.

#### `tdd:history` and `tdd:stats`
```bash
php artisan tdd:history <reference>
php artisan tdd:stats
```
`tdd:history` shows every recorded status of a draft test (oldest first) with the time spent in each status. `tdd:stats` shows how many tracked tests are in each status and the number, average, fastest and slowest red to green cycles (from a `red`, `failed` or `error` status to the next `passed`).

### 5. `tdd:promote` - Graduation Phase (Move to CI)
```bash
php artisan tdd:promote <reference> [options]
```
**Options:**
- `--target=Feature|Unit` - Target directory override
- `--new-file=TestName` - Custom file name
- `--class=ClassName` - Custom class name
- `--keep-draft` - Keep original draft file
- `--force` - Overwrite without confirmation and promote even if the last status is not `passed`
- `--run` - Run the promoted test in its target suite after promotion

Promotes mature tests to main test suite with audit trail preservation. Only tests whose last status recorded by `tdd:test` is `passed` are promoted, unless `--force` is given.

## 🔍 Filter and Group Options

Laravel TDDraft provides powerful filtering capabilities across all commands:

### Command-Specific Filters

#### `tdd:list` Command Filters
```bash
# Filter by test type
php artisan tdd:list --type=feature
php artisan tdd:list --type=unit

# Filter by directory path
php artisan tdd:list --path=Auth
php artisan tdd:list --path=Api/V1

# Filter by status (comma separated, case-insensitive)
php artisan tdd:list --status=passed
php artisan tdd:list --status=failed,error
php artisan tdd:list --status=unknown   # tests without recorded status

# Filter by reference (partial match)
php artisan tdd:list --reference=tdd-20250727142530-Abc123
php artisan tdd:list --reference=tdd-20250727   # every draft created on 2025-07-27

# Show detailed view with status history
php artisan tdd:list --details

# Combine filters (all of them must match)
php artisan tdd:list --type=feature --path=Auth --status=failed --details
```

#### `tdd:test` Command Filters
```bash
# Filter by test name pattern
php artisan tdd:test --filter="user registration"
php artisan tdd:test --filter="login"

# Filter by specific reference
php artisan tdd:test --filter="tdd-20250727142530-Abc123"

# Run with additional options
php artisan tdd:test --filter="api" --coverage --parallel
```

### Pest Group System

Every draft test is automatically tagged with multiple groups for flexible filtering:

```php
it('user can register', function (): void {
    // Test implementation
})
->group('tddraft', 'feature', 'tdd-20250727142530-Abc123');
```

#### Group Types:
- **`tddraft`** - Identifies all TDDraft tests
- **`feature`/`unit`** - Test type classification
- **`tdd-YYYYMMDDHHMMSS-RANDOM`** - Unique reference for individual test tracking

#### Direct Pest Filtering:
```bash
# Run only draft tests (all)
pest --testsuite=tddraft

# Run only feature draft tests
pest --testsuite=tddraft --group=feature

# Run only unit draft tests
pest --testsuite=tddraft --group=unit

# Run specific test by reference
pest --testsuite=tddraft --group=tdd-20250727142530-Abc123

# Run multiple groups
pest --testsuite=tddraft --group=feature,unit
```

### Status-Based Management

Use the status tracking system to filter by test stability:

```bash
# List tests and check their status
php artisan tdd:list --details

# Example output shows status information:
# 📊 ✅ Passed   - Ready for promotion
# 📊 ❌ Failed   - Needs attention
# 📊 ⏭️ Skipped  - Review implementation
# 📊 🎯 Promoted - Already moved to CI

# Only the tests in a given status
php artisan tdd:list --status=passed            # Ready for promotion
php artisan tdd:list --status=failed,error      # Needs attention
```

### Reference-Based Operations

Each test gets a unique reference for precise operations:

```bash
# Create test (generates reference)
php artisan tdd:make "User login validation"
# Output: Reference: tdd-20250727142530-Abc123

# Run specific test by reference
php artisan tdd:test --filter="tdd-20250727142530-Abc123"

# Promote specific test
php artisan tdd:promote tdd-20250727142530-Abc123

# Find a draft from (part of) its reference
php artisan tdd:list --reference=Abc123
```

### Advanced Filtering Examples

```bash
# Find all authentication-related tests
php artisan tdd:list --path=Auth --details

# Run only feature tests for API
php artisan tdd:test --filter="api" 
pest --testsuite=tddraft --group=feature | grep -i api

# Batch operations on specific test types
php artisan tdd:list --type=unit --status=passed  # Find unit tests ready for promotion

# Status tracking analysis
php artisan tdd:list --status=failed,error --details  # Find tests needing attention
```

### JSON Output

`tdd:list --json` and `tdd:test --json` print a single JSON document on stdout and nothing else, for dashboards and CI. The keys are always present, in this order.

```bash
php artisan tdd:list --status=failed,error --json
```
```json
{
    "total": 1,
    "filters": {
        "type": null,
        "path": null,
        "status": ["failed", "error"],
        "reference": null
    },
    "tests": [
        {
            "reference": "tdd-20250727142530-Abc123",
            "name": "user can login",
            "type": "feature",
            "status": "failed",
            "status_updated_at": "2025-07-27T14:30:00+00:00",
            "file": "UserCanLoginTest.php",
            "path": "Auth/UserCanLoginTest.php",
            "created": "2025-07-27 14:25:30"
        }
    ]
}
```

`status` is `unknown` and `status_updated_at` is `null` for a test without recorded status. All filters work with `--json`; `--details` has no effect.

```bash
php artisan tdd:test --json
```
```json
{
    "success": false,
    "exit_code": 1,
    "filter": null,
    "summary": {
        "total": 2,
        "passed": 1,
        "failed": 1,
        "error": 0,
        "skipped": 0
    },
    "tests": [
        {
            "reference": "tdd-20250727142530-Abc123",
            "name": "it user can login",
            "file": "tests/TDDraft/Auth/UserCanLoginTest.php",
            "status": "failed",
            "time": 0.021
        }
    ]
}
```

One entry per Pest test case, read from Pest's JUnit report: `status` is `passed`, `failed`, `error` or `skipped`, `time` is in seconds, `reference` is `null` when the test case cannot be linked to a draft. The exit code is the one of Pest, as without `--json`. Status tracking still happens.

On error (invalid `--status`, no `tests/TDDraft` directory, Pest not installed), the output is `{"error": "<message>"}` with exit code 1.

```bash
# References of the draft tests that are not green
php artisan tdd:test --json | jq -r '.tests[] | select(.status != "passed") | .reference'

# Number of failed drafts, for a dashboard
php artisan tdd:list --status=failed --json | jq '.total'
```

## 📚 Documentation

For detailed documentation, examples, and advanced usage, please visit our comprehensive wiki:

**🌟 [Complete Documentation & Examples Wiki](https://github.com/Grazulex/laravel-tddraft/wiki)**

### Quick Links:
- 📚 [Full Documentation](https://github.com/Grazulex/laravel-tddraft/wiki)
- 🚀 [Installation & Quick Start](https://github.com/Grazulex/laravel-tddraft/wiki/Installation)
- 🔧 [Configuration](https://github.com/Grazulex/laravel-tddraft/wiki/Configuration)
- 💡 [Advanced Examples](https://github.com/Grazulex/laravel-tddraft/wiki/Examples)
- 🎯 [Best Practices](https://github.com/Grazulex/laravel-tddraft/wiki/Best-Practices)
- 🧪 [Generated Test Structure](https://github.com/Grazulex/laravel-tddraft/wiki/Commands#generated-test-structure)
- 📊 [Coverage & JSON Reporting (`tdd:test`)](https://github.com/Grazulex/laravel-tddraft/wiki/Commands#3-tddtest---run-draft-tests)

## 💡 Examples

### Basic TDD Workflow

```bash
# 1. Setup (one-time)
php artisan tdd:init

# 2. Create failing test (Red phase)
php artisan tdd:make "User can register with valid email"

# 3. Run tests and implement code (Green phase)
php artisan tdd:test --filter="register"

# 4. List and manage your tests
php artisan tdd:list --details

# 5. Promote stable tests to CI
php artisan tdd:promote tdd-20250727142530-Abc123
```

### Advanced Usage

For comprehensive examples including:
- **Real-world TDD workflows**
- **Advanced filtering techniques**
- **Team collaboration patterns**
- **Integration with CI/CD**
- **Performance optimization**

**👉 Visit our [Examples Wiki](https://github.com/Grazulex/laravel-tddraft/wiki/Examples)**

## 🧪 Testing

Laravel TDDraft follows its own philosophy - all tests are organized using the TDD workflow with **complete isolation between test environments**:

### Test Architecture

```
tests/
├── Feature/           # Package's production tests (for CI)
├── Unit/             # Package's production tests (for CI)
└── TDDraft/          # Draft tests (isolated, never affects CI)
```

### Running Tests

```bash
# Install dependencies
composer install

# Run the main CI test suite (production tests only)
pest                  # Runs tests/Unit + tests/Feature
pest --coverage       # With coverage for production tests

# Run specific production test groups
pest --group=unit     # Unit tests only
pest --group=feature  # Feature tests only

# TDDraft workflow (completely separate)
php artisan tdd:test  # Runs only tests/TDDraft/** tests
php artisan tdd:list  # Manage draft tests
```

### Test Isolation Benefits

**For Package Development:**
- Production tests (`tests/Unit/`, `tests/Feature/`) ensure package stability
- CI pipeline only runs production tests - never broken by experimental code
- Draft tests demonstrate package capabilities without affecting main suite

**For Package Users:**
- Your existing `tests/Unit/` and `tests/Feature/` remain unchanged
- TDDraft adds `tests/TDDraft/` for safe TDD practice
- No interference between production and draft test environments

### Writing Tests for This Package

If you're contributing to Laravel TDDraft itself, follow the same TDD principles:

1. Write failing tests first
2. Implement minimal code to make them pass  
3. Refactor while keeping tests green

The package tests itself using the standard Laravel/Pest approach, while providing TDDraft workflow for users.

## 🔧 Requirements

- **PHP**: ^8.4 (8.4, 8.5 and 8.6 are tested; 8.6 requires Laravel 13)
- **Laravel**: ^12.0 or ^13.0
- **Pest**: ^3.0 or ^4.0 (for testing framework)

### Optional Dependencies

- **PHPUnit**: ^11.0 or ^12.0 (alternative to Pest)
- **Docker**: For containerized development (optional)

## 🤝 Contributing

We welcome contributions! Please see our [Contributing Guide](CONTRIBUTING.md) for details.

## 🔒 Security

If you discover a security vulnerability, please review our [Security Policy](SECURITY.md) before disclosing it.

## 💖 Support This Package

Laravel TDDraft is free, open source and maintained on my own time. If it saves you hours, here is how you can give back:

- ⭐ **Star the repository** — it helps other developers find it
- 🐦 **Share it** with your team and network
- 💖 **[Sponsor on GitHub](https://github.com/sponsors/Grazulex)**, **[buy me a coffee](https://buymeacoffee.com/grazulex)** or **[donate via PayPal](https://paypal.me/strauven)** — every contribution funds maintenance, new features and Laravel upgrades

## 📄 License

Laravel TDDraft is open-sourced software licensed under the [MIT license](LICENSE.md).

---

**Made with ❤️ for the Laravel community**

### Resources

- [📖 Documentation Wiki](https://github.com/Grazulex/laravel-tddraft/wiki)
- [💬 Discussions](https://github.com/Grazulex/laravel-tddraft/discussions)
- [🐛 Issue Tracker](https://github.com/Grazulex/laravel-tddraft/issues)
- [📦 Packagist](https://packagist.org/packages/grazulex/laravel-tddraft)

### Community Links

- [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md) - Our code of conduct
- [CONTRIBUTING.md](CONTRIBUTING.md) - How to contribute
- [SECURITY.md](SECURITY.md) - Security policy
- [RELEASES.md](RELEASES.md) - Release notes and changelog
