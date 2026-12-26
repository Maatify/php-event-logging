# EL-DEC-013: `read()` in all six domains

- **Decision ID:** EL-DEC-013
- **Status:** ACTIVE
- **Date:** 2026-12-26
- **Decision Authority:** Project Owner
- **Supersedes:** EL-DEC-009, later item 3 only
- **Scope / Concern:** Which domains can read events forward from a saved position
- **Canonical Contract / Current Owner:** [Package Reference §8](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#8-cursor-reads)

## Context

Only BehaviorTrace and DiagnosticsTelemetry had `read()`, and no reason for the difference is recorded. Item 3 of the later work in [EL-DEC-009](EL-DEC-009-FIRST-RELEASE-SCOPE.md) left the other four domains out of the first release, and required a decision about them before the first Stable release.

## Decision

This decision replaces that item. The rest of EL-DEC-009 stays in force.

1. AuthoritativeAudit, AuditTrail, SecuritySignals and DeliveryOperations get `read()`, as part of the first release.
2. It has the same signature, order, default limit, lazy reading and failures as in the two domains that have it. Each domain has its own `{Domain}CursorDTO`.
3. In AuthoritativeAudit it reads the log table, like `find()`. It does not read the outbox.

## Rationale

- `read()` continues forward from a saved position, which `find()` cannot do. Exports and archiving need this in every domain.
- Adding a method to a public interface breaks the hosts that implement it. [EL-DEC-008](EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md) allows the change now.

## Consequences

- A host that implements the query interface of one of these four domains must add the method.
- `read()` still has no filters. Adding them needs a separate decision.
- The existing indexes on time and ID serve the new reads, so the schema does not change.
