# EL-DEC-007: Which classes a host can extend

- **Decision ID:** EL-DEC-007
- **Status:** ACTIVE
- **Date:** 2026-12-24
- **Decision Authority:** Project Owner
- **Scope / Concern:** Which public classes stay open for inheritance
- **Canonical Contract / Current Owner:** `EVENT_LOGGING_PACKAGE_REFERENCE.md` for the contract. It describes the current behavior until the change is implemented

## Context

Of the public classes, 33 are not `final`. For 21 of them no reason is recorded, and similar classes in other domains are already `final`.

## Decision

1. The six default policies and the six recorders stay open.
2. These 21 classes become `final`:
   - the MySQL writers of all six domains;
   - the cursor query repositories of AuditTrail, BehaviorTrace and DiagnosticsTelemetry;
   - the storage exceptions of all six domains;
   - both Admin Query exceptions of AuditTrail, SecuritySignals and BehaviorTrace.

## Rationale

- Extending a default policy to change one rule is useful.
- The recorders have no interface, so a closed class would leave a host no way to replace one in its tests.
- After a stable release, closing a class breaks a contract, but opening one does not. A class without a reason to be open is therefore closed now.

## Consequences

- A host cannot extend these 21 classes. To replace storage it implements the interface in `Repository`.
- This change comes after EL-DEC-005 and EL-DEC-006, because they replace some of the same classes.
