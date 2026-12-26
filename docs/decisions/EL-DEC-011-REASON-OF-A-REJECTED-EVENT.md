# EL-DEC-011: Reason of a rejected event

- **Decision ID:** EL-DEC-011
- **Status:** ACTIVE
- **Date:** 2026-12-25
- **Decision Authority:** Project Owner
- **Supersedes:** EL-DEC-009, required item 1, only for the reason of a rejected event
- **Scope / Concern:** When the failure report of a fail-open recorder can contain the message of an exception
- **Canonical Contract / Current Owner:** [Package Reference §7](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#7-failure-behavior)

## Context

Item 1 of [EL-DEC-009](EL-DEC-009-FIRST-RELEASE-SCOPE.md) keeps the message of every exception out of the reports. When `record()` rejects an invalid event, the report therefore names only the class of the exception. The developer cannot see which argument was wrong.

## Decision

This decision makes one exception to item 1 of EL-DEC-009. The rest of that item and [EL-DEC-010](EL-DEC-010-FAILURE-REPORT-CONTENT.md) stay in force.

1. When the package's own command rejects the arguments of `record()`, the report contains the message of that exception under the key `reason`.
2. Such a message is a fixed text of the package. It can name an argument, but it never contains a value of the event.
3. The message of any other exception stays out of the reports. This includes an exception of the same class that a host policy, a writer or an extended recorder throws.

## Rationale

- An invalid argument is a mistake in the host's code, and the message says how to correct it.
- The package writes these messages itself, so it can guarantee that they contain no event data. It cannot guarantee this for other exceptions.

## Consequences

- A change to a command must keep its messages free of event values.
- Tests check the reason in all five domains, and that an exception from host code gives none.
