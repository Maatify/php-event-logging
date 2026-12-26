# Deferred Scope

This document owns the capabilities that the package does not have yet. [EL-DEC-017](../decisions/EL-DEC-017-NOTHING-MOVES-PAST-THE-FIRST-RELEASE.md) requires all of them before the first release and sets their order. Nothing here is implemented, except where a section says so. Nothing here authorizes an implementation: the Owner approves the design of each item first.

## Reporting and dashboards

All six domains have [reports](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#reports), as [EL-DEC-019](../decisions/EL-DEC-019-REPORTS.md) decided. A query across domains would need its own Owner decision.

## Archiving and retention

[EL-DEC-020](../decisions/EL-DEC-020-ARCHIVING-AND-RETENTION.md) decided the design, and the [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#archiving-and-retention) describes the behavior. AuditTrail and BehaviorTrace are implemented. The other domains follow the same design, one at a time, in this order: SecuritySignals, AuthoritativeAudit, DiagnosticsTelemetry, DeliveryOperations. In AuthoritativeAudit, only the log can be moved and nothing is deleted. The outbox stays the authoritative record, so losing the archive loses no audit evidence.

The package works correctly without archiving. Archiving to MongoDB is rejected, and partitioning is not part of the design.

The host sets the retention period, and can change it at any time without a schema change. These are starting points, not rules:

| Domain | Days | Reason |
|---|---|---|
| AuthoritativeAudit | Never deleted by the package | Legal and compliance duties |
| AuditTrail | 90 | High volume |
| SecuritySignals | 180 | Security investigations |
| BehaviorTrace | 180 | Accountability |
| DiagnosticsTelemetry | 30 | Short technical value |
| DeliveryOperations | 180 | Disputes with providers |

When a person asks for erasure, prefer to anonymize events in the five fail-open domains, and do not remove governance history. The host must document its own policy, because the legal duty depends on where it operates.

## Delivery retries

DeliveryOperations records attempts and does not perform them. The package does not compute the next attempt yet, and sending stays with the host. Retries must meet these requirements:

- **Bounded.** Retries must have a limit. The baseline is five attempts.
- **Exponential backoff.** The wait must grow after each attempt, for example 1 minute, 5 minutes, 15 minutes, 1 hour and 6 hours. The times are an example, but the backoff is not.
- **A final state.** After the last attempt, a terminal failure must be recorded. The package has the status `FAILED_PERMANENT` for this.
- **Discoverable.** Terminal failures must be findable by a query or in the host's interface.

## Further test measurements

The required gates measure neither code coverage nor mutation score. EL-DEC-017 requires three additions:

- a coverage report, with a target such as 85% of lines and branches;
- mutation testing, for example with Infection;
- a target for the mutation score, once mutation testing exists.

## Never part of this package

These always belong to the host:

- controllers, routes, middleware and user interfaces, including every dashboard and report screen;
- permissions for viewing events, and finding out who the actor is;
- exports, translated text, and the names behind actor IDs;
- orchestration that is specific to one host, and analysis across systems.
