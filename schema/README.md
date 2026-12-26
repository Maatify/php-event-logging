# Event Logging Schema Layout

[Storage and Schema](../docs/architecture/STORAGE_AND_SCHEMA.md) explains the design rules, and the [Package Reference](../EVENT_LOGGING_PACKAGE_REFERENCE.md#archiving-and-retention) covers archiving and retention.

This directory holds one SQL file per logging domain, and one for each optional archive table. Each file's header records the policies of its tables.

## Canonical table names

| Domain | Schema file | Table |
| --- | --- | --- |
| AuthoritativeAudit | [`schema.maa_event_logging_authoritative_audit.sql`](schema.maa_event_logging_authoritative_audit.sql) | `maa_event_logging_authoritative_audit_outbox`, `maa_event_logging_authoritative_audit_pending`, `maa_event_logging_authoritative_audit_log` |
| AuditTrail | [`schema.maa_event_logging_audit_trail.sql`](schema.maa_event_logging_audit_trail.sql) | `maa_event_logging_audit_trail` |
| SecuritySignals | [`schema.maa_event_logging_security_signals.sql`](schema.maa_event_logging_security_signals.sql) | `maa_event_logging_security_signals` |
| BehaviorTrace | [`schema.maa_event_logging_behavior_trace.sql`](schema.maa_event_logging_behavior_trace.sql) | `maa_event_logging_behavior_trace` |
| DiagnosticsTelemetry | [`schema.maa_event_logging_diagnostics_telemetry.sql`](schema.maa_event_logging_diagnostics_telemetry.sql) | `maa_event_logging_diagnostics_telemetry` |
| DeliveryOperations | [`schema.maa_event_logging_delivery_operations.sql`](schema.maa_event_logging_delivery_operations.sql) | `maa_event_logging_delivery_operations` |
| AuditTrail archive, optional | [`schema.maa_event_logging_audit_trail_archive.sql`](schema.maa_event_logging_audit_trail_archive.sql) | `maa_event_logging_audit_trail_archive` |
| BehaviorTrace archive, optional | [`schema.maa_event_logging_behavior_trace_archive.sql`](schema.maa_event_logging_behavior_trace_archive.sql) | `maa_event_logging_behavior_trace_archive` |

## Applying the schema

The package does not run migrations. Apply the files of the domains you use with your own migration tooling. An archive table is needed only to archive events. It must be in the database of its original table and always have the same columns. AuthoritativeAudit needs all three of its tables. If its log is in another database, create the whole file there as well, or only the log table.

## Ownership

Each domain has its own storage model and failure policy, so there is no shared generic log table. The files here are the only copies.
