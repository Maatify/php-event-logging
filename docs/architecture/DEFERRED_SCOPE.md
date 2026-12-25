# Deferred Scope

This document owns the list of capabilities that the package does not have now and may get later. Nothing here is implemented, and nothing here authorizes an implementation: each item needs a separate Owner approval. [EL-DEC-009](../decisions/EL-DEC-009-FIRST-RELEASE-SCOPE.md) keeps all of them out of the first release.

## Reporting and dashboards

The package has no reports, trends or dashboard summaries, and no aggregates except the counts of an Admin Query result. The [Admin Query roadmap](../roadmap/ADMIN_QUERY_API_ROADMAP.md) calls them Phase 5. They would be separate for each domain. A query across domains would need its own Owner decision.

## Outbox worker

The package does not copy AuthoritativeAudit events from the outbox to the log. The [pipeline document](AUTHORITATIVE_AUDIT_PIPELINE.md#requirements-for-a-worker) owns the requirements for a worker that does. Moving events to another database is part of the same item.

## Archiving

The package does not archive or delete events, and it works correctly without either. The only model that a later version may use is a move from MySQL to MySQL. It must be enabled explicitly, its trigger must be documented, and losing an archive must not affect the authoritative record.

**Tables**

- Each table of the five fail-open domains may get a counterpart with the suffix `_archive`, in a separate SQL file. The AuthoritativeAudit log may get one as well. The outbox is never moved and stays the authoritative record.
- An archive table has the same columns and the same important indexes, and no foreign keys.

**Moving events**

1. Choose events older than the domain's retention period, in the order `occurred_at ASC, id ASC`, starting after the checkpoint.
2. Insert one batch into the archive table and verify the number of rows.
3. Delete the batch from the original table only after that succeeds.
4. Save the checkpoint atomically with the move, so that a crash neither loses nor repeats events.

A failed batch stays in the original table and can be repeated, and repeated failures must be visible to operators. Reasonable starting values are one run per day outside busy hours and batches of 10,000 rows. An archiver copies events as they are.

Each source table and processor needs its own checkpoint with the time and ID of the last event. Earlier documents reserved the table name `log_processing_checkpoints`, which lacks the mandatory prefix, so the design must settle the name.

**Reading**

Recent ranges read the original table and older ranges the archive. A range that covers both merges the results by `occurred_at` and `id`.

Archiving to MongoDB is rejected. Partitioning is not part of this design.

## Retention

The host decides how long events are kept, and applies that policy to the five fail-open domains. The retention period must be adjustable without a schema change. These are starting points, not rules:

| Domain | Days | Reason |
|---|---|---|
| AuthoritativeAudit | Not deleted by default | Legal and compliance duties |
| AuditTrail | 90 | High volume |
| SecuritySignals | 180 | Security investigations |
| BehaviorTrace | 180 | Accountability |
| DiagnosticsTelemetry | 30 | Short technical value |
| DeliveryOperations | 180 | Disputes with providers |

When a person asks for erasure, prefer to anonymize events in the five fail-open domains, and do not remove governance history. The host must document its own policy, because the legal duty depends on where it operates.

## Delivery retries

DeliveryOperations records attempts and does not perform them. The package has no retry worker. Whoever operates retries, normally the host, must meet these requirements:

- **Bounded.** Retries must have a limit. The baseline is five attempts.
- **Exponential backoff.** The wait must grow after each attempt, for example 1 minute, 5 minutes, 15 minutes, 1 hour and 6 hours. The times are an example, but the backoff is not.
- **A final state.** After the last attempt, a terminal failure must be recorded. The package has the status `FAILED_PERMANENT` for this.
- **Discoverable.** Terminal failures must be findable by a query or in the host's interface.

## Further test measurements

The required gates measure neither code coverage nor mutation score. Three additions are optional:

- a coverage report, with a target such as 85% of lines and branches;
- mutation testing, for example with Infection;
- a target for the mutation score, once mutation testing exists.

## Separate packages

Each domain could become a Composer package of its own. No such package exists or is planned, and names for them are not decided.

## Never part of this package

These always belong to the host:

- controllers, routes, middleware and user interfaces, including every dashboard and report screen;
- permissions for viewing events, and finding out who the actor is;
- exports, translated text, and the names behind actor IDs;
- orchestration that is specific to one host, and analysis across systems.
