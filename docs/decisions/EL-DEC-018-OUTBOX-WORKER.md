# EL-DEC-018: Outbox worker

- **Decision ID:** EL-DEC-018
- **Status:** ACTIVE
- **Date:** 2026-12-26
- **Decision Authority:** Project Owner
- **Supersedes:** the last consequence of [EL-DEC-016](EL-DEC-016-EVENT-READERS.md)
- **Superseded By:** in part. [EL-DEC-020](EL-DEC-020-ARCHIVING-AND-RETENTION.md) replaces the statement that only the worker runs its own transactions
- **Scope / Concern:** How AuthoritativeAudit events get from the outbox to the log
- **Canonical Contract / Current Owner:** [Package Reference §10](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#outbox-worker) for the behavior; the [pipeline document](../architecture/AUTHORITATIVE_AUDIT_PIPELINE.md) for the design

## Context

The recorder writes to the outbox, and the read methods use the log. Nothing connected the two, so a host had to write a worker before it could read a single authoritative audit event.

## Decision

1. The package contains `AuthoritativeAuditOutboxWorker`. The host runs it regularly, such as from cron.
2. A new table, `maa_event_logging_authoritative_audit_pending`, lists the events that are not in the log yet. The recorder adds a row together with the outbox row, in the same transaction. The worker removes it when the event is copied.
3. The outbox is never changed.
4. Copying an event twice leaves one row in the log, and several workers can run at the same time.
5. A failed event is tried again with a growing wait. After 10 attempts, or another number that the host chooses, it is set aside for manual handling.
6. The result of a run contains the numbers that an alert needs.
7. The log can be in another database. The worker then takes a second connection.
8. The log gets a `risk_level` column, and reading returns it.

This replaces the consequence in [EL-DEC-016](EL-DEC-016-EVENT-READERS.md) that the AuthoritativeAudit reader returns nothing until the host fills the log.

## Rationale

- A saved position in the outbox would not be safe. A slow transaction can add an event behind that position, and the worker would never see it. A row for each waiting event has no such gap.
- Attempts and errors need a place, and the outbox must not change.
- Without the risk level, a reader could not find the most important fact about an event.

## Consequences

- Recording an authoritative audit event inserts two rows instead of one.
- The worker runs its own transactions. It is the only class of the package that does.
- The worker is `final`, and a host creates it with `AuthoritativeAuditFactory::createOutboxWorker()` or `EventLoggingBindings`.
