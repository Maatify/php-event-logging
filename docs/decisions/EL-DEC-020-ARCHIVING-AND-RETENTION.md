# EL-DEC-020: Archiving and retention

- **Decision ID:** EL-DEC-020
- **Status:** ACTIVE
- **Date:** 2026-12-26
- **Decision Authority:** Project Owner
- **Supersedes:** in the second consequence of [EL-DEC-018](EL-DEC-018-OUTBOX-WORKER.md), the statement that only the worker runs its own transactions
- **Scope / Concern:** How old events leave the original tables, how they are read afterwards, and who decides about it
- **Canonical Contract / Current Owner:** [Package Reference §10](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#archiving-and-retention) for the behavior; [Deferred scope](../architecture/DEFERRED_SCOPE.md#archiving-and-retention) for the domains that are still missing

## Context

[EL-DEC-017](EL-DEC-017-NOTHING-MOVES-PAST-THE-FIRST-RELEASE.md) requires archiving to MySQL, reading from the archive, and retention before the first release. Until now, the package never deleted an event.

## Decision

1. Each domain can have an archive table with the suffix `_archive`, in its own SQL file and in the same database. It has the same columns and the same important indexes. A host that does not archive does not create it, and nothing changes for that host.
2. Each domain gets an archiver, which the host runs, such as from cron:

   | Method | Effect |
   |---|---|
   | `archive()` | Moves events older than the given number of days to the archive table |
   | `deleteArchived()` | Permanently deletes such events from the archive table |
   | `deleteWithoutArchiving()` | Permanently deletes such events from the original table |

3. The host gives the number of days in every call. There is no default, and nothing is moved or deleted by itself.
4. The events are moved in batches of up to 1000. The copy and the deletion of a batch are one transaction.
5. No position is saved. A moved event is no longer in the original table, so the next run finds the rest by itself.
6. `createReader($pdo, includeArchive: true)` reads both tables as if they were one, in pages, cursor reads and reports. Without this option, a reader uses only the original table.
7. AuthoritativeAudit can only move events of its log. The package deletes none of them, and never changes the outbox.
8. The domains are implemented one at a time, starting with AuditTrail.

## Rationale

- A saved position would miss an event that is stored late with an old time. It would also need another table.
- Smaller batches than the 10,000 rows that were planned earlier hold their locks for a shorter time.
- One transaction needs both tables in one database. With two databases, a crash could leave an event in both of them.

## Consequences

- The package can now permanently delete events, in the five fail-open domains only and only when the host asks for it.
- The archiver runs its own transactions, like the outbox worker.
- Legal duties about keeping and deleting events stay with the host.
