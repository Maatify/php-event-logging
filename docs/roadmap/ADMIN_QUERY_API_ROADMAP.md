# Admin Query API Roadmap

This document owns the order of the Admin Query work that remains. Phases 0 to 4 are complete: all six logging domains have Admin Query. The [architecture](../architecture/ADMIN_QUERY_API_ARCHITECTURE.md) describes the result.

Nothing here authorizes an implementation, a tag or a release. [EL-DEC-017](../decisions/EL-DEC-017-NOTHING-MOVES-PAST-THE-FIRST-RELEASE.md) requires both phases before the first release and sets their place in the remaining work.

## Phase 5 — Reporting and dashboard summary contracts

**Status:** Not started. It can start only when all of these are true:

- pagination is complete and stable in all six domains;
- the pre-RC consolidation is complete, as [Phase A](../blueprints/PRE_RC_RELEASE_CLOSURE_SEQUENCE.md#phase-a--pre-rc-contract--documentation-consolidation) of the closure sequence records;
- the Owner has approved the design.

Define and implement reporting contracts for all six domains, such as counts, trends, aggregates and dashboard summaries that fit each domain.

The work proceeds one domain at a time. Each domain needs its own reviewed design, implementation, tests and documentation. The order is:

1. AuditTrail
2. BehaviorTrace
3. SecuritySignals
4. AuthoritativeAudit
5. DiagnosticsTelemetry
6. DeliveryOperations

Only an explicit, documented decision may change the order, and no domain may be left out. A query across domains needs a separate architecture decision. Reporting must not be mixed into changes of Admin Query pagination.

## Phase 6 — Host integration documentation and validation

**Status:** Not started. It is part of the closure work in EL-DEC-017, after all other items.

- Document how a host wires, authorizes, filters, sorts, pages and exposes Admin Query and the reporting contracts. Controllers, routes, permissions, screens, translated text and exports stay with the host.
- Search the maintained host repositories for the [removed pagination wrapper](../architecture/ADMIN_QUERY_API_ARCHITECTURE.md#the-earlier-pagination-wrapper-stays-removed). The search covers imports, construction, implementations of the interface, calls, DTOs, factories, bindings, tests and documentation.
- Move every use that is found to Admin Query, and verify the change in the host repository where it was found. Neither step brings the wrapper back. When the SecuritySignals wrapper was removed, no host was known to have fully adopted it. No such statement is recorded for the other three domains.
- Verify how hosts use DeliveryOperations as well. The audit of that domain, dated 2026-07-23, could not access any host repository and left this check open. It says nothing about searches made elsewhere, and none is recorded in this repository as complete.

## Rules for both phases

1. The work stays separate from recording and from cursor reads, and does not change them as a side effect.
2. Every contract change is intentional, tested and listed in `CHANGELOG.md`, within the limits of [EL-DEC-008](../decisions/EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md).
3. Schema changes need separate approval.
4. The six domains stay isolated. AuthoritativeAudit stays fail-closed, and the other five stay fail-open at the recorder.
