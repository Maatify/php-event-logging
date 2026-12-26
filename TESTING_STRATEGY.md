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
| PSR-4 autoload | `composer dump-autoload --optimize --strict-psr` | Quality |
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
| Release artifact, only for a release | `composer verify:release -- <version> <full-commit-sha>` | [Release Artifact Verification](#release-artifact-verification), started by hand |

`composer format` applies the style with PHP CS Fixer and the non-risky ruleset in
[`.php-cs-fixer.dist.php`](https://github.com/Maatify/php-event-logging/blob/main/.php-cs-fixer.dist.php).

`composer test` runs Unit, Regression and Integration.

The `CI Gate` job is the only check that branch protection needs. It fails when any required job fails, is
cancelled, or is skipped although the change is relevant.

## What the tests must prove

These rules apply to every change. A new domain, filter, exception or extension point needs the tests of its row.

| Subject | The tests must prove |
|---|---|
| Commands and request DTOs | Required fields, rejection of invalid values and structures, limits, and immutability |
| Result DTOs | Construction, null handling, date format, and the exact JSON keys and values |
| Policies and sanitizers | Allowed and normalized values, rejected input, metadata size limits, and the treatment of secrets that the [Package Reference](EVENT_LOGGING_PACKAGE_REFERENCE.md#metadata-and-secrets) gives each domain in metadata, payloads, URL queries and URL paths |
| Recorders | Both ways to record, one-time codes and session secrets that never reach a writer, the injected clock, the policy and sanitizers applied before writing, and the DTO that reaches the writer |
| Factories, providers and container definitions | In all six domains, each one builds the right reader, which reads the table of its domain on the host's connection. Each one also builds the right recorder and passes on the host's connection, clock and policy, where it accepts one. The five fail-open domains also receive the optional logger, and AuthoritativeAudit accepts none |
| Outbox worker | On real MySQL: a recorded event becomes readable with every value unchanged, no committed event is missed, copying twice leaves one row, a failed event is tried again and then set aside without stopping the others, a held event is skipped, and an unreachable database counts no attempt |
| Archiving and retention | On real MySQL: only events older than the given age are moved or deleted, a moved event keeps every value, a failed batch changes nothing and keeps the batches before it, nothing is moved to an archive table with different columns, a held event is skipped, two runs at the same time share the events, and neither a run nor a recorder waits for the other. A reader that includes the archive returns the same pages, cursor reads and reports as before the events were moved |
| AuthoritativeAudit failures | Invalid input and every storage failure reach the caller as the documented exception, nothing is swallowed, and there is no fallback logger |
| Failures in the other five domains | The recorder never throws, whatever the failure. Only PHP itself rejects an argument of the wrong type before the recorder runs. A fallback logger that is present receives the expected report, with the right level and content, for a failed recording and for dropped or replaced data. The formatted output of a real logger contains no message or trace of the exception or of those before it, except the fixed reason of an event that the package's own command rejects, and only the codes that the [Package Reference](EVENT_LOGGING_PACKAGE_REFERENCE.md#7-failure-behavior) allows. Recording also stays fail-open when there is no logger and when the logger itself fails. The report never causes another recording. A repository that is called directly still throws |
| Repositories, without a database | SQL and parameters, filters, cursor conditions, order, and the translation of database failures |
| Repositories, on real MySQL | The shipped `schema/*.sql` files, writing and reading in all six domains, every kind of filter, date boundaries, cursor order when events share a time, limits, corrupt JSON, the caller's transaction and storage failures |
| Admin Query | [Agreement between counts, filters and events](docs/architecture/ADMIN_QUERY_API_ARCHITECTURE.md#design-rules) in every domain |
| Reports | On real MySQL: the same number of events as a page with the same filters, for every filter; both ends of the range; events without an actor, an actor ID, an entity type, an IP address, a route name, a provider or an error code; the average and longest duration, with and without events that have none; AuthoritativeAudit events before and after the worker has copied them; every interval when the clock changes, in a session with another time zone; periods without events; and the longest trend. Without a database: time zones that skip or repeat midnight, an hour or a day, and rejection of invalid arguments before any query |
| Architecture | No generic logger, recorder, event DTO, reader, repository or table, no host or framework code, no routes or user interface, only typed accessors in the providers, apart from `withRequestContext()` in the one for recording, and isolated domains |
| Public contract | Signatures, factory and accessor names, exception classes and the root namespace change only on purpose. `read()` stays covered in every domain. [`public-contract.txt`](tests/Fixtures/public-contract.txt) holds every public signature as PHP declares it, with what the host can inherit but without PHPDoc types, and a change of the contract updates it in the same pull request |

- A mocked connection is enough for SQL, parameters and exception translation. It cannot replace real MySQL for the schema, JSON functions, native prepared statements or indexes.
- Recorders, readers, factories, the providers and repositories are the critical path and must always be covered.
- Package behavior must not change only to make a test easier.
- Tests and examples stay at package level and use no framework or host application.
- Until the first Stable release, the contract tests describe the current contract, and a change that [EL-DEC-008](docs/decisions/EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md) allows updates them in the same pull request. After that release they protect the released contract.

Test classes end with `Test`. Test methods start with `test` or use the `#[Test]` attribute.

## Before the first release

This gate applies to the first versioned release of any kind, including an RC. All gates above must pass on the exact commit to be released, including Integration on real MySQL and every example. The documentation must match the code, and the public contract must have no unintended change. The [release closure sequence](docs/blueprints/PRE_RC_RELEASE_CLOSURE_SEQUENCE.md) owns the full list. Passing the gates does not authorize a release.

The evidence stays in Git and pull requests. It does not become a document in this repository.

## Real MySQL

`composer test:integration` and `composer test:consumer` start their own MySQL server and need no setup.
Both use [`tests/Infrastructure/with-mysql.sh`](tests/Infrastructure/with-mysql.sh) and
[`compose.yaml`](tests/Infrastructure/compose.yaml), which:

1. check the prerequisites;
2. start MySQL 8.0.46 under a unique Compose project, on a free loopback port, with a random password and
   in-memory storage;
3. wait until the test user can run a query;
4. print the version of the server and run the command;
5. fail if the command left a table behind;
6. remove the server, whether the command passed or failed.

Set `EVENT_LOGGING_TEST_MYSQL_VERSION` to run against another MySQL image tag. The Integration job of CI runs on 8.0.46 and
8.4.13, and the other jobs run on 8.0.46.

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
  reads the events of the five fail-open domains back through the readers that each of them gives, and finds the
  `AuthoritativeAudit` event in the outbox, runs the outbox worker, and reads the event back as well. It also checks that
  `AuthoritativeAudit` fails closed and the other domains fail open when storage is gone;
- `verify.php` also records `AuthoritativeAudit` inside a transaction that the consumer owns, and checks from a second
  connection that the event is stored on commit, discarded on rollback, and that a failed write leaves the
  transaction open for the consumer;
- `examples.php` runs every file in `examples/` and checks its output and the rows it stores, then checks that
  the examples that store or read events exit with an error when the tables are missing. An example that is
  not listed there fails the run.

## Release Artifact Verification

`composer verify:release -- <version> <full-commit-sha>` checks what a consumer would receive for one exact version,
such as `1.0.0-rc.1`. The checkout must be clean and at that commit. The command needs Git, `tar` and Composer, and no
network, database or `vendor/`. The workflow `Release Artifact Verification` runs the same command on `main`.

It builds the `git archive` and the `composer archive` of the commit, prints their SHA-256 hashes and those of the
release files, and checks the obligations that the pinned Library Presentation Standard §20.2 names:

| Obligation | The command checks |
|---|---|
| `RP-MANIFEST` | `composer.json` is valid, names this package and declares no other version |
| `RP-FILES` | Both archives contain every file of the commit except those that are only for the repository, all required files, and no secrets or development files |
| `RP-DIST` | Every file is identical to the commit, and no relative link in the documents is broken |
| `RP-CL-STRUCT` | `CHANGELOG.md` has one undated section for the version, and it is the newest |
| `RP-ID-TARGET`, `RP-INSTALL` | `README.md` names the version and shows how to install exactly that version |
| `RP-SEC-LIFECYCLE` | `SECURITY.md` names the version |

A pass is only the mechanical part. For `RP-ID-TARGET`, `RP-INSTALL`, `RP-SEC-LIFECYCLE`, `RP-NO-FALSE-PUB`,
`RP-TIME-SCOPE` and `RP-CL-SEMANTIC`, the Lead reads the release files and records the acceptance for the same commit and
version. Until a release is prepared, the command fails, because the documents name no version yet.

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
