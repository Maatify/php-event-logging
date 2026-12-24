# Testing Strategy

This document describes every verification gate of `maatify/php-event-logging`, the local command that runs it,
and the job in [`.github/workflows/ci.yml`](https://github.com/Maatify/php-event-logging/blob/main/.github/workflows/ci.yml)
that runs the same command.

The repository is a reusable Composer library and deliberately does not track `composer.lock`. Dependency
resolution therefore uses `composer update`; the generated lock file is temporary and must not be committed.

## Prerequisites

- PHP 8.4, 8.5 or 8.6 with `ext-json`, `ext-mbstring` and `pdo_mysql`.
- Composer 2.10 or later. CI pins 2.11.3.
- Docker with Docker Compose, for the Integration and Consumer Verification Harness gates only. The PHP test
  runner itself never runs in Docker.
- `actionlint` for the workflow gate.

## Gates

Run the commands from the repository root, after
`composer update --no-interaction --prefer-dist --no-progress`.

| Gate | Local command | CI job |
|---|---|---|
| Composer manifest | `composer validate --strict` | Quality |
| Platform requirements | `composer check-platform-reqs` | Every PHP job; the Harness checks its own consumer project |
| PHP syntax | `find src tests examples -type f -name '*.php' -print0 \| xargs -0 -n 1 php -l` | Quality |
| PHP style, without changing files | `composer format:check` | Quality |
| PHPStan, level max, on `src`, `tests` and `examples` | `composer analyse` | Quality, Latest, Lowest |
| Dependency audit | `composer audit --no-interaction --abandoned=fail` | Quality |
| Unit | `composer test:unit` | Latest, Lowest |
| Regression, including the schema and PHP range checks | `composer test:regression` | Latest, Lowest |
| Integration on real MySQL | `composer test:integration` | Integration, Lowest |
| Consumer Verification Harness and examples | `composer test:consumer` | Consumer Verification Harness |
| Workflow lint | `actionlint .github/workflows/ci.yml` | Workflow Lint |
| Whitespace | `git diff --check <base-sha> <head-sha>` | Whitespace |

`composer format` applies the style with PHP CS Fixer and the non-risky ruleset in
[`.php-cs-fixer.dist.php`](.php-cs-fixer.dist.php).

`composer test` runs Unit, Regression and Integration.

The `CI Gate` job is the only check that branch protection needs. It fails when any required job fails, is
cancelled, or is skipped although the change is relevant.

## Real MySQL

`composer test:integration` and `composer test:consumer` start their own MySQL server and need no setup.
Both use [`tests/Infrastructure/with-mysql.sh`](tests/Infrastructure/with-mysql.sh) and
[`compose.yaml`](tests/Infrastructure/compose.yaml), which:

1. check the prerequisites;
2. start MySQL 8.0.46 under a unique Compose project, on a free loopback port, with a random password and
   in-memory storage;
3. wait until the test user can run a query;
4. run the command;
5. fail if the command left a table behind;
6. remove the server, whether the command passed or failed.

Set `EVENT_LOGGING_TEST_MYSQL_VERSION` to run against another MySQL image tag. CI runs 8.0.46.

The script gives the command `EVENT_LOGGING_TEST_MYSQL_DSN`, `EVENT_LOGGING_TEST_MYSQL_USER` and
`EVENT_LOGGING_TEST_MYSQL_PASSWORD`. A test that finds one of them missing fails, and PHPUnit treats a skipped or
incomplete test as a failure, so missing infrastructure can never look like a pass.

To run part of the suite, pass PHPUnit options after `--`:

```bash
composer test:integration -- --filter RecorderToMysqlTest
```

## Consumer Verification Harness

`composer test:consumer` creates a clean Composer project twice, each time with a new MySQL server, and installs
the package in it as a dependency. In each run:

- `composer check-platform-reqs` checks the dependencies installed in the consumer project;
- `verify.php` records a `DeliveryOperations` command through its own factory and compares the returned DTO
  with the values it sent;
- `verify.php` records all six domains through `EventLoggingProviderFactory` and through `EventLoggingBindings`,
  reads the events back, and checks that `AuthoritativeAudit` fails closed and the other
  domains fail open when storage is gone;
- `verify.php` also records `AuthoritativeAudit` inside a transaction that the consumer owns, and checks from a second
  connection that the event is stored on commit, discarded on rollback, and that a failed write leaves the
  transaction open for the consumer;
- `examples.php` runs every file in `examples/` and checks its output and the rows it stores, then checks that
  the examples that store or read events exit with an error when the tables are missing. An example that is
  not listed there fails the run.

## Dependency and PHP versions

CI tests PHP 8.4, 8.5 and 8.6. Each job first runs
[`check-php.php`](tests/Infrastructure/check-php.php), which prints the installed PHP version and fails if it is not
a Stable release of the expected minor version.

The Latest, Integration and Quality jobs resolve dependencies for the PHP version they run on. `composer.json`
sets `config.platform.php` to the minimum version, so these jobs remove that setting first. To do the same, work in
a disposable copy of the repository:

```bash
composer config --unset platform
composer update --no-interaction --prefer-dist --no-progress
```

These jobs and the Lowest job keep Composer's downloaded archives in a cache between runs, so that GitHub does not
refuse repeated downloads. The cache holds no `vendor/` directory, does not affect which versions are chosen, and is
not needed for a run to pass. The Consumer Verification Harness does not use it.

The Lowest job keeps the setting and resolves the oldest supported dependencies on PHP 8.4:

```bash
composer update --prefer-lowest --prefer-stable --no-interaction --prefer-dist --no-progress
composer check-platform-reqs
composer analyse
composer test
```

A local run proves only the PHP version it ran on.
