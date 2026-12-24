# Admin Query Architecture

This document explains how Admin Query is designed and records the Owner decisions behind it. All six logging domains implement it. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#9-admin-query) owns the contract, and the [roadmap](../roadmap/ADMIN_QUERY_API_ROADMAP.md) owns the work that remains.

## Two ways to read

The package reads events in two ways. [Cursor reads](PRIMITIVE_READ_QUERY_SUPPORT_DESIGN.md) suit sequential work such as exports. Admin Query suits administrative screens that need filters, pages and totals.

The two have separate interfaces. Work on Admin Query or on reports must not change cursor reads as a side effect. Until the first versioned release, [EL-DEC-001](../decisions/EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md) governs contract changes.

## Responsibilities

| Owner | Responsibility |
|---|---|
| This package | Filters and their validation, SQL and parameters, selected columns, allowed sort keys, row mapping, request and result types, exceptions |
| `maatify/php-persistence` | Page and page size normalization, offsets, running the counts, applying the order, `LIMIT` and `OFFSET`, page metadata |
| The host | Controllers, routes, permissions, the names behind IDs, translated text, screens and exports |

This package must not copy or replace the mechanics of `maatify/php-persistence`, and must not expose its classes in a public signature.

## Design rules

**One API for each domain.** Each domain has its own interface, filters, SQL, row mapper, exceptions and tests. There is no generic repository and no query across domains.

**Counts and events agree on the filters.**

- `total` counts the rows that the package's mandatory conditions allow. There are none today, so it counts the whole table.
- `filtered` and the page of events use the same conditions and parameters, which one method builds.
- A mandatory condition that is added later must apply to all three queries.

**Safe SQL.**

- A caller can never supply a column name or an SQL expression. Sort keys come from a fixed list.
- Every query names its columns instead of using `SELECT *`.
- The SQL given to the paginator contains no `ORDER BY`, `LIMIT` or `OFFSET`.
- A named placeholder appears only once in a statement, because native prepared statements do not allow it to be reused. Cursor reads follow the same rule.

**Fixed order.** Every domain has a default order and a tie-breaker. `id` is only the tie-breaker, and a caller cannot sort by it.

**One row mapper.** Both ways to read use the same mapper in a domain, so a stored row always gives the same item. Only the BehaviorTrace and DiagnosticsTelemetry mappers use the domain policy. In the other four domains the policy belongs to recording and does not affect reading.

**Small constructors.** An Admin Query repository takes a `PDO`, and in BehaviorTrace and DiagnosticsTelemetry also an optional policy. It creates its other parts itself. No constructor parameter exists only for tests.

**Visible failures.** Reading never fails open. Each failure is wrapped once, in the exception that the [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#11-exceptions) assigns to it, and keeps the original failure.

**No transactions.** A repository never starts, commits or rolls back a transaction.

Joins, caching, approximate counts and cursor pagination are not part of Admin Query. Adding one needs its own approval.

## Owner decisions

The Owner approved the Admin Query contract of each domain before it was implemented: SecuritySignals on 2026-07-15, AuthoritativeAudit on 2026-07-16, DiagnosticsTelemetry on 2026-07-22 and DeliveryOperations on 2026-07-24. The approvals for AuditTrail and BehaviorTrace were recorded without a date. These decisions still apply:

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

AuditTrail, BehaviorTrace, SecuritySignals and AuthoritativeAudit once had a pagination service built on cursor reads (`{Domain}PaginatedQueryInterface`, `{Domain}PaginatedQueryService` and their page and cursor DTOs). It was added after `maatify/event-logging` `v1.0.0` and was never part of a release. Admin Query replaced it, and the old classes were deleted in the same change.

- The wrapper must not return, not even as a deprecated layer, without a new explicit Owner decision. It must not be added to the other two domains either.
- Its interfaces, DTOs, JSON keys and paging behavior are not a compatibility target.
- A host that still uses it moves to Admin Query in its own repository. Such use does not bring the wrapper back.
