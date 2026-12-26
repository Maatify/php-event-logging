# Admin Query Architecture

This document explains how Admin Query and the reports are designed and records the Owner decisions about Admin Query. All six logging domains implement Admin Query. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#9-admin-query) owns the contract, and the [roadmap](../roadmap/ADMIN_QUERY_API_ROADMAP.md) owns the work that remains.

## Two ways to read

The package reads events in two ways. [Cursor reads](PRIMITIVE_READ_QUERY_SUPPORT_DESIGN.md) suit sequential work such as exports. Admin Query suits administrative screens that need filters, pages and totals.

The two have separate interfaces. Work on Admin Query or on reports must not change cursor reads as a side effect. Until the first Stable release, [EL-DEC-008](../decisions/EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md) governs contract changes.

## Responsibilities

| Owner | Responsibility |
|---|---|
| This package | Mandatory conditions, filters and their validation, SQL and parameters, selected columns, allowed sort keys, row mapping, request and result types, exceptions |
| `maatify/php-persistence` | Page and page size normalization, offsets, running the counts, applying the order, `LIMIT` and `OFFSET`, page metadata |
| The host | Controllers, routes, permissions, the names behind IDs, translated text, screens and exports |

This package must not copy or replace the mechanics of `maatify/php-persistence`, and must not expose its classes in a public signature.

## Design rules

**One API for each domain.** Each domain has its own interface, filters, SQL, row mapper, exceptions and tests. There is no generic repository and no query across domains.

**Counts and events agree on the filters.**

- `total` counts the rows that the package's mandatory conditions allow. There are none today, so it counts everything that the reader reads: the whole table, or both tables with the [archive](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#archiving-and-retention).
- `filtered` and the page of events use the same conditions and parameters, which one method builds.
- A mandatory condition that is added later, such as an ownership or visibility rule, must apply to all three queries.
- Every domain must prove this agreement with focused Unit tests and with Integration tests on real MySQL that use native prepared statements. The proof covers mandatory conditions, null handling, date boundaries, type and ID pairs, and parameter normalization, where they apply to the domain.

**Safe SQL.**

- A caller can never supply a column name or an SQL expression. Sort keys come from a fixed list.
- Every query names its columns instead of using `SELECT *`.
- The SQL given to the paginator has no `ORDER BY`, `LIMIT` or `OFFSET` of its own. Only a page that includes the archive has them inside its derived table, where the rows taken from each table are limited. That limit is always high enough for the requested page, and can be higher than the page needs. The paginator still decides the page and applies its own order, limit and offset. The SQL follows the other rules of `PdoPaginationQueryDescriptor` for SQL and parameters.
- A named placeholder appears only once in a statement, because native prepared statements do not allow it to be reused. Cursor reads follow the same rule.

**Fixed order.** Every domain has a default order and a tie-breaker. `id` is only the tie-breaker, and a caller cannot sort by it.

**One row mapper.** Both ways to read use the same mapper in a domain, so a stored row always gives the same item. The policy belongs to recording and does not affect reading, so an event is returned as it was stored.

**Small constructors.** An Admin Query repository takes only a `PDO` and, in a domain with an [archive](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#archiving-and-retention), whether to include it. It creates its other parts itself. No constructor parameter exists only for tests.

**Visible failures.** Reading never fails open. The repository translates only the failures that the package owns, and each translated exception keeps the original as its previous exception:

- A database failure, a failure while the pagination runs, or an invalid stored row becomes the domain's storage exception. It must never become an execution exception, and it is not wrapped again.
- A pagination configuration or query definition that `maatify/php-persistence` rejects becomes the domain's execution exception.

An invalid request throws its own exception directly. This exception is separate from the one for commands and cursor queries, so that a host can answer a wrong filter without also catching recording errors. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#11-exceptions) owns this contract.

**No transactions.** A repository that reads never starts, commits or rolls back a transaction.

Joins, caching, approximate counts and cursor pagination are not part of Admin Query. Adding one needs its own approval.

## Reports

Reports count events for the same screens: `summarize()` and `trend()`, as [EL-DEC-019](../decisions/EL-DEC-019-REPORTS.md) decided. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#reports) owns the contract. The design rules above apply to them, with these additions:

- **The filters come from Admin Query.** A report takes the Admin Query request and uses the conditions and parameters that the same method builds for a page, so its number of events equals `filtered`. A new filter or mandatory condition therefore reaches the reports as well, and an Integration test proves the agreement for every filter.
- **Separate interface and repository.** `{Domain}ReportInterface` is not part of `{Domain}AdminQueryInterface`, so work on reports does not change pagination. Its repository takes the same arguments as the one for Admin Query. It does not use the paginator.
- **PHP calculates the periods.** `CONVERT_TZ()` returns null on a server without time zone tables, and an offset alone is wrong when the clock changes. PHP finds where each period starts, and the query sorts the events into them in one pass, with integers that the package calculated.
- **Limits before the query.** A missing date, a wrong length of the lists or too many periods is rejected before the database is used, with the exception for an invalid Admin Query request.
- **Only shared shapes are shared.** The count of a value, the count of an actor, a point of a trend and the interval mean the same in every domain and are in `Common`. The summary, the grouped columns and the queries belong to the domain, and so does the count of an event key with its durations in DiagnosticsTelemetry and of a channel or provider with its status in DeliveryOperations.

## Owner decisions

The Owner approved the Admin Query contract of each domain before it was implemented: SecuritySignals on 2026-07-15, AuthoritativeAudit on 2026-07-16, DiagnosticsTelemetry on 2026-07-22 and DeliveryOperations on 2026-07-24. The approvals for AuditTrail and BehaviorTrace were recorded without a date. These decisions still apply:

### BehaviorTrace and DiagnosticsTelemetry read without a policy

These two domains were approved with a policy that also applied to reading. [EL-DEC-005](../decisions/EL-DEC-005-STORED-AND-RETURNED-EVENTS.md) replaced that rule on 2026-12-24.

### ID filters without a type filter

In SecuritySignals, AuthoritativeAudit, DiagnosticsTelemetry and DeliveryOperations, an ID filter is valid without its type filter. The Owner decided this for SecuritySignals on 2026-07-14, and the later approvals adopted it.

The package is a general library, and a host may identify an actor by type, by ID, by both or by neither. An index that starts with the type cannot serve a filter on the ID alone, so such a query may scan more rows. That is a documented cost and not a reason to reject the filter.

AuditTrail and BehaviorTrace were approved with the opposite rule: an ID filter requires its type filter.

### DeliveryOperations filters every stored column

The package offers a filter for every column of the DeliveryOperations table, and the host decides which ones to use. Some of these columns have no index, including `provider`, `error_code`, `attempt_no`, `scheduled_at` and `metadata`.

These filters must not be removed silently because of their cost. If a need for an index is proven, it is a separate schema change.

### Narrower filters in SecuritySignals and DiagnosticsTelemetry

These domains do not filter by event ID, route name, metadata or free text. SecuritySignals also has no filter for the IP address or user agent, and DiagnosticsTelemetry has none for the duration. The values are still part of the returned events.

### The earlier pagination wrapper stays removed

AuditTrail, BehaviorTrace, SecuritySignals and AuthoritativeAudit once had a pagination wrapper around cursor reads that consisted of these classes:

- `{Domain}PaginatedQueryInterface`
- `{Domain}PaginatedQueryService`
- `{Domain}QueryPageDTO`
- `{Domain}QueryCursorDTO`

It was added after `maatify/event-logging` `v1.0.0` and was never part of a release. Admin Query replaced it, and the old classes were deleted in the same change.

- The wrapper must not return, not even as a deprecated layer, without a new explicit Owner decision. It must not be added to the other two domains either.
- The `{Domain}Reader` of [EL-DEC-016](../decisions/EL-DEC-016-EVENT-READERS.md) is not this wrapper. It has no paging, DTO or JSON of its own and only passes calls to Admin Query, to the cursor reads and to the [reports](#reports).
- The interfaces, DTOs, JSON keys and paging behavior of the wrapper are not a compatibility target.
- A host that still uses it moves to Admin Query in its own repository. Such use does not bring the wrapper back.
