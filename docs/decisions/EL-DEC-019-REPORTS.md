# EL-DEC-019: Reports for each domain

- **Decision ID:** EL-DEC-019
- **Status:** ACTIVE
- **Date:** 2026-12-26
- **Decision Authority:** Project Owner
- **Scope / Concern:** How a host gets counts, trends and summaries of the stored events
- **Canonical Contract / Current Owner:** [Package Reference §9](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#reports) for the behavior; the [Admin Query architecture](../architecture/ADMIN_QUERY_API_ARCHITECTURE.md#reports) for the design; the [roadmap](../roadmap/ADMIN_QUERY_API_ROADMAP.md) for the progress

## Context

[EL-DEC-017](EL-DEC-017-NOTHING-MOVES-PAST-THE-FIRST-RELEASE.md) requires reports for each domain before the first release. Without them, a host that needs a count for a chart must read every event or query the tables of the package itself.

## Decision

1. Each `{Domain}Reader` gets two methods, which use the filters of the domain's Admin Query request:
   - `summarize()` returns the number of events, the number of different actors, and the most frequent values;
   - `trend()` returns the number of events for each hour, day, week or month in the time zone that the host gives. A period without events is returned with 0.
2. A summary lists the most frequent values of these fields:

   | Domain | Fields |
   |---|---|
   | AuditTrail | event key; actor; entity type |
   | BehaviorTrace | action; actor; entity type |
   | SecuritySignals | signal type; severity; actor; IP address |
   | AuthoritativeAudit | action; risk level; actor; target type |
   | DiagnosticsTelemetry | event key, with the average and longest duration; severity; route name |
   | DeliveryOperations | status; channel with status; provider with status; error code |

3. `after` and `before` are required in a report. A list has at most 100 entries, and a trend has at most 1000 periods.
4. Reports only read. They need no change of a table.
5. DeliveryOperations counts events and not messages, because one message has several events.
6. The domains are implemented one at a time, in the order of the roadmap.

## Rationale

- With the filters of Admin Query, a number on a screen agrees with the list of events behind it.
- A required range prevents a report that reads a whole table by mistake.
- The day of a user is not a day in UTC, and its length changes when the clock changes. The package therefore calculates the periods from the time zone and does not leave them to the host.

## Consequences

- The counts, the periods and the interval are the same in every domain, so their types are in `Common`. Each domain keeps its own report interface, queries, summary and exceptions.
- This adds to the readers of [EL-DEC-016](EL-DEC-016-EVENT-READERS.md), whose three methods do not change. The constructor of a reader takes the report interface as a third argument, once its domain has reports.
- Screens, permissions, exports and the names behind IDs stay with the host. There is no query across domains.
