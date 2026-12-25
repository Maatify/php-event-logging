# Contributing to maatify/php-event-logging

Thank you for your interest in contributing to **maatify/php-event-logging**! We welcome contributions that help improve this package.

**maatify/php-event-logging** is a standalone, framework-agnostic Composer library. It is designed to be completely independent of any host application architecture or framework. As a reusable library, `composer.lock` must not be committed to the repository.

## Ways to Contribute

You can contribute to this project in several ways:

* **Reporting Bugs:** If you find a bug, please report it via GitHub Issues.
* **Improving Documentation/Examples:** Clarifying instructions, fixing typos, or adding new examples in the `docs/` and `examples/` directories.
* **Fixing Package-Local Behavior:** Resolving bugs or edge cases within the boundaries of the package itself.
* **Improving Tests/Static Analysis:** Adding test cases, improving coverage, or fixing PHPStan issues.
* **Improving MySQL/PDO Package-Owned Repositories:** Optimizing queries or fixing issues related strictly to our defined database schema interactions.
* **Improving Domain-Specific Logging Behavior:** Enhancing the logic for our six specific logging domains (AuthoritativeAudit, AuditTrail, SecuritySignals, BehaviorTrace, DiagnosticsTelemetry, DeliveryOperations).

## Project Structure

When navigating the project, you will encounter the following directories:

* `src/` — Contains all the production source code.
* `tests/` — Contains Unit, Integration, and Regression tests.
* `docs/` — Contains the Usage Guide and architecture documents.
* `examples/` — Contains standalone example scripts that CI runs. [Examples](#examples) lists their rules.
* `schema/` — Contains one SQL schema file per domain and an index of them.

## Local Verification Before a Pull Request

[`TESTING_STRATEGY.md`](TESTING_STRATEGY.md) lists every gate, its local command and its CI job. Before opening a
pull request, run at least:

```bash
composer update --no-interaction --prefer-dist --no-progress
composer validate --strict
composer format:check
composer analyse
composer test
composer test:consumer
```

`composer test` and `composer test:consumer` start and remove their own MySQL server, so they need Docker.

`composer format` fixes the PHP style.

## Package Distribution Status

This package is in **Development / Pre-Stable**. `maatify/php-event-logging` is registered on [Packagist](https://packagist.org/packages/maatify/php-event-logging), but no Stable or RC release, or other published exact SemVer version, is claimed under this package identity. Stable consumer installation remains tied to a future Owner-approved release.

## Architectural Rules

These documents own the rules that every contribution must follow:

* [Logging Architecture](docs/architecture/LOGGING_ARCHITECTURE.md): what each part does, isolation of the six domains, no framework and no generic logger, and where a failure stops.
* [Storage and Schema](docs/architecture/STORAGE_AND_SCHEMA.md): MySQL only, tables that belong to one domain, and a `PDO` connection that the host provides.
* [Package boundaries](EVENT_LOGGING_PACKAGE_REFERENCE.md#14-package-boundaries): what the package does not provide.

Code must also never refer to the namespace of a host application.

## Examples

Every script in `examples/` must:

* be plain PHP that uses only the public API and no framework;
* read its connection from `DB_DSN`, `DB_USER` and `DB_PASSWORD`, and contain no credentials or secrets;
* run on its own and exit with an error when a step fails;
* have an entry in `tests/ConsumerVerificationHarness/examples.php`, which checks its output and stored rows;
* be linked from the capability table of the [Usage Guide](docs/guides/USAGE_GUIDE.md).

## Documentation

Each fact has one owner. The [Package Reference](EVENT_LOGGING_PACKAGE_REFERENCE.md) owns the contract, the [Usage Guide](docs/guides/USAGE_GUIDE.md) owns the way to use it, and other documents link to them.

## Pull Request Guidelines

* **Keep PRs focused:** Try to solve one specific issue per Pull Request.
* **Update tests and docs:** If you change behavior, you must update the relevant tests and documentation.
* **Mention BC impact:** If your change breaks backward compatibility (BC), clearly state this in the PR description.
* **Do not change public API casually:** Architectural or public API changes require prior discussion and owner approval before implementation.
* **Update CHANGELOG:** For notable changes, please update `CHANGELOG.md` adhering to the "Keep a Changelog" format.

## Security

If you discover a security vulnerability, please **do not report it in a public issue**.

Security vulnerabilities must follow [SECURITY.md](SECURITY.md). Instead of public issues, please review the security policy and report it privately via email to [support@maatify.dev](mailto:support@maatify.dev).
