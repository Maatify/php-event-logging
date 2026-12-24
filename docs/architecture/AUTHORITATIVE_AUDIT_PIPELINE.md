# Authoritative Audit Pipeline

This document owns the design of the two AuthoritativeAudit tables and the requirements for the worker that connects them. The package does not contain that worker.

## The two tables

| Table | Role | Written by |
|---|---|---|
| `maa_event_logging_authoritative_audit_outbox` | The authoritative record | The recorder, inside the host's transaction |
| `maa_event_logging_authoritative_audit_log` | A copy for reading | A worker that the host provides |

```text
Host transaction: business change + outbox row
        ↓ commit
Worker of the host (not in this package)
        ↓
Log table → cursor reads and Admin Query
```

- When the two tables differ, the outbox is right. Losing the log loses no audit evidence.
- Outbox rows are immutable: once written, an event is never changed.
- Outbox rows are not deleted by default. That is a separate retention rule, which [Deferred scope](DEFERRED_SCOPE.md#retention) owns.
- The package reads only the log. Without a running worker, new events do not appear there, and the rows that it already holds stay readable.

## Why it fails closed

An audited change must not exist without its audit record. The recorder therefore writes in the same transaction as the change and lets every failure reach the caller, who rolls back. A fallback logger would hide exactly the failure that matters, so this domain has none.

The [Usage Guide](../guides/USAGE_GUIDE.md#record-an-authoritative-audit-event) shows the transaction.

## Requirements for a worker

A worker is [deferred scope](DEFERRED_SCOPE.md) for this package. Whoever writes one, in a host or in a later version, must meet these requirements:

- **Idempotent.** Copying the same event twice must leave one row. `event_id` is unique in both tables and links them.
- **Bounded retries.** Retry with exponential backoff. After a configurable number of attempts, 10 by default, set the event aside for manual handling.
- **Visible.** Raise an alert when the oldest event that is not copied exceeds a limit, for example 5 minutes, and whenever an event is set aside.
- **Outbox unchanged.** The worker must not update or delete outbox rows. It keeps attempts and errors elsewhere.

The log may be in another database, such as an audit warehouse. The package then needs a connection to that database for reading.
