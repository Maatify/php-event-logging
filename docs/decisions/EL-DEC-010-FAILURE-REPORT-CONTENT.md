# EL-DEC-010: Content of failure reports

- **Decision ID:** EL-DEC-010
- **Status:** ACTIVE
- **Date:** 2026-12-25
- **Decision Authority:** Project Owner
- **Scope / Concern:** What a fail-open recorder reports to the PSR-3 logger, and who is responsible for exceptions that reach the host
- **Canonical Contract / Current Owner:** [Package Reference §7](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#7-failure-behavior)

## Context

[EL-DEC-009](EL-DEC-009-FIRST-RELEASE-SCOPE.md) requires safe failure reports before the first release. It names the class and code of the exception and the SQLSTATE, and excludes the message. The independent review of [issue #24](https://github.com/Maatify/php-event-logging/issues/24) found that the other fields of a report, and the text of exceptions that reach the host, had no recorded decision.

## Decision

This decision adds to item 1 of EL-DEC-009 and changes nothing in it.

1. A report also contains the MySQL error number.
2. A report contains the request and correlation ID of the event, when the event has them.
3. A report can contain the event key, signal type or action, and the size, severity or duration that caused a warning.
4. An exception that reaches the host keeps its message and its previous exception. The host is responsible for what it shows or logs of them.

## Rationale

- The SQLSTATE alone often does not identify the cause of a database failure.
- Without the IDs, a lost event cannot be traced. This matters most in DeliveryOperations, whose reports have no name of the event.
- The host needs the original failure to handle it, and only the host knows where its exceptions are shown.

## Consequences

- The host must not put secrets in the fields that a report contains.
- The Package Reference lists the exact keys and warns about the messages of exceptions.
