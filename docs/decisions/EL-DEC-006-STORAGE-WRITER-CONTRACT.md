# EL-DEC-006: One storage writer contract

- **Decision ID:** EL-DEC-006
- **Status:** ACTIVE
- **Date:** 2026-12-24
- **Decision Authority:** Project Owner
- **Scope / Concern:** The name of the interface that stores events, and how a host builds its MySQL implementation
- **Canonical Contract / Current Owner:** `EVENT_LOGGING_PACKAGE_REFERENCE.md` for the contract. It describes the current behavior until the change is implemented

## Context

The interface that stores an event is called `BehaviorTraceWriterInterface` in one fail-open domain and `{Domain}LoggerInterface` in the other four. Its method is `write()`, except in DeliveryOperations, where it is `log()`. All of them do the same work.

A host can also build a MySQL writer in two ways: through its public constructor, or through `createWriter()` or `createLogger()` of the domain factory. Both take the same single argument.

## Decision

1. In all five fail-open domains the interface is `{Domain}WriterInterface` with the method `write()`, and the MySQL class is `{Domain}WriterMysqlRepository`. The parameter of the recorder is `$writer`.
2. AuthoritativeAudit keeps `AuthoritativeAuditOutboxWriterInterface`.
3. The factories of all six domains lose their public method that builds only the writer. A host that needs a writer alone calls its constructor.

## Rationale

- Names that differ without a difference in meaning mislead. "Logger" is also easy to confuse with the PSR-3 logger that the same factories accept.
- "Outbox" states a real difference: AuthoritativeAudit writes to the outbox inside the caller's transaction.
- One way to build a writer is enough. No code, test or example of this package uses the factory methods outside the factories.

## Consequences

- A host that implements or names one of the four `{Domain}LoggerInterface` types, or its MySQL class, must use the new name. In DeliveryOperations its method `log()` becomes `write()`.
- A host that passes `$logger` by name to the recorder of AuditTrail or SecuritySignals must pass `$writer`.
- The factory methods are removed before the renaming, in a separate pull request.
- The fail-open and fail-closed behavior, the SQL and the stored values do not change.
