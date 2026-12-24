# EL-DEC-002: Multi Capability source topology

- **Decision ID:** EL-DEC-002
- **Status:** ACTIVE
- **Date:** 2026-12-24
- **Decision Authority:** Project Owner
- **Scope / Concern:** Layout and namespaces of `src/`
- **Canonical Contract / Current Owner:** `EVENT_LOGGING_PACKAGE_REFERENCE.md` §3 for the declared topology and public namespaces; the pinned Package Building Standard §5 for placement rules

## Context

The Package Building Standard requires one declared source topology before the first Stable release. The package had none, and it used directories that the standard does not define: `Infrastructure/Mysql/`, `Recorder/`, root `Provider/` and root `Bootstrap/`.

The six logging domains could be placed either as six capabilities of one event-logging package, or as six domains that each contain capabilities. The second form adds a directory level to almost every public name.

## Decision

The Owner chose **Source Topology: Multi Capability**.

1. The package itself is the event-logging domain. `AuthoritativeAudit`, `AuditTrail`, `SecuritySignals`, `BehaviorTrace`, `DiagnosticsTelemetry` and `DeliveryOperations` are its capabilities.
2. Files are placed as `src/{Capability}/{Responsibility}/`, with a technology directory below the responsibility where needed, such as `Repository/Mysql/`.
3. The project keeps the name "logging domain" for each of the six. In the standard's topology terms, each one is a capability.
4. Old class names get no aliases, as [EL-DEC-001](EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md) allows.

## Rationale

This is the shorter of the two valid layouts, and other Maatify packages already use it. The six already have separate contracts, storage and failure policies, so another level would add no isolation.

## Consequences

- The isolation of the six logging domains, the One-Domain Rule and their failure policies do not change.
- Class names do not change. Only their namespaces and paths do.
- `src/` root holds only package-wide responsibilities: `Adapter/`, `Common/`, `Exception/`, `Facade/` and `Factory/`.
- Changing the topology or the capability list needs a new Owner decision.
