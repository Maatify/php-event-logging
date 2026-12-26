# Authoritative Audit Pipeline

This document owns the design of the three AuthoritativeAudit tables and of the worker that connects them. [EL-DEC-018](../decisions/EL-DEC-018-OUTBOX-WORKER.md) records the decision. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#outbox-worker) owns the exact behavior, and the [Usage Guide](../guides/USAGE_GUIDE.md#make-authoritative-audit-events-readable) shows how to run the worker.

## The tables

| Table | Role | Written by |
|---|---|---|
| `maa_event_logging_authoritative_audit_outbox` | The authoritative record | The recorder, inside the host's transaction |
| `maa_event_logging_authoritative_audit_pending` | The events that are not in the log yet, with their attempts | The recorder adds a row, and the worker changes and removes it |
| `maa_event_logging_authoritative_audit_log` | A copy for reading | The worker |

```text
Host transaction: business change + outbox row + pending row
        ↓ commit
Outbox worker, which the host runs regularly
        ↓
Log table → cursor reads, Admin Query and reports
```

- When the outbox and the log differ, the outbox is right. Losing the log loses no audit evidence.
- Outbox rows are immutable: once written, an event is never changed.
- Outbox rows are not deleted. That is a separate retention rule, which [EL-DEC-020](../decisions/EL-DEC-020-ARCHIVING-AND-RETENTION.md) owns: the package never deletes them.
- The package reads only the log. While no worker runs, new events do not appear there, and the rows that it already holds stay readable.

## Why it fails closed

An audited change must not exist without its audit record. The recorder therefore writes in the same transaction as the change and lets every failure reach the caller, who rolls back. A fallback logger would hide exactly the failure that matters, so this domain has none.

The [Usage Guide](../guides/USAGE_GUIDE.md#record-an-authoritative-audit-event) shows the transaction.

## How the worker copies an event

Each event has its own short transaction:

1. Lock the pending row by its primary key. When another worker holds it, skip the event.
2. Insert the outbox row into the log. In one database, the server copies it itself. A row that the log already has stays as it is.
3. Delete the pending row and commit.

This design follows from these rules:

- **No event is missed.** The pending row becomes visible with the commit of the host. A slow transaction therefore delays its event but cannot hide it, as it could with a saved position.
- **Repeating is harmless.** `event_id` is unique in every table and links the rows of an event.
- **The recorder does not wait for an event in progress.** The worker locks one row at a time by its primary key. Only when another worker has just removed that row can MySQL lock the gap around it, and that short transaction then ends at once.
- **One bad event does not stop the others.** Its failure is counted in the pending row.
- **A database that cannot be reached is not the fault of an event.** The run stops, and no attempt is counted.
- **Values are copied as they are stored.** The worker does not decode the payload or change a time.

The columns differ in two names: `payload` becomes `changes`, and `created_at` becomes `occurred_at`. The outbox has no IP address and no user agent, so these columns of the log stay empty.

## A log in another database

The log can be in another database, such as an audit warehouse. The worker then gets a second connection for it, and the reader uses that connection too. The two databases have no common transaction, so the worker commits the log first and removes the pending row afterwards. After a crash between the two steps, the event is copied again, which changes nothing.

The event then passes through PHP, so `max_allowed_packet` of the log's server must be large enough for it. The worker checks this first and counts a larger event as failed, because the server would otherwise close the connection. The limit of the outbox's server must be large enough too. When it is not, MySQL cuts the payload that it returns, and the log rejects it with the codes `22032 3140`.

## Maintenance

Run the statements of this section with the isolation level `READ COMMITTED`:

```sql
SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED;
```

With the default level of MySQL they lock ranges of both tables. A host transaction that records events at the same time could then wait or end in a deadlock, and its change would be lost. `READ COMMITTED` avoids most of these locks, but not all: MySQL removes deleted rows later, and until then a rebuild can still lock ranges of the pending table while its statement runs. Therefore add events in small parts, commit each part on its own, and do not rebuild while another long transaction is open, such as a backup or an export.

- **Events that were set aside** stay in the pending table with the class and codes of their last failure. Fix the cause and call `retrySetAside()`.
- **To rebuild the log,** or to copy events that have no pending row, add the missing rows and let the worker run. Repeat this statement with the next range of `o.id` until the end of the outbox:

```sql
INSERT INTO maa_event_logging_authoritative_audit_pending (event_id, created_at)
SELECT o.event_id, o.created_at
FROM maa_event_logging_authoritative_audit_outbox o
LEFT JOIN maa_event_logging_authoritative_audit_pending p ON p.event_id = o.event_id
WHERE p.event_id IS NULL AND o.id BETWEEN 1 AND 1000
ORDER BY o.id;
```

Events that the log already has are copied again without an effect.

- **An event without an outbox row** has the last error `The outbox has no row for the event.` Retrying does not help. It means that the host recorded outside a transaction and the outbox row failed, or that someone deleted the outbox row. Find out which change has no audit record, and then remove the pending rows:

```sql
DELETE p
FROM maa_event_logging_authoritative_audit_pending p
LEFT JOIN maa_event_logging_authoritative_audit_outbox o ON o.event_id = p.event_id
WHERE p.set_aside_at IS NOT NULL AND o.event_id IS NULL;
```
