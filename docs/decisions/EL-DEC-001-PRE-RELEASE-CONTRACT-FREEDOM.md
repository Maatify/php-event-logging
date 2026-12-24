# EL-DEC-001: Pre-release contract freedom

- **Decision ID:** EL-DEC-001
- **Status:** ACTIVE
- **Date:** 2026-12-24
- **Decision Authority:** Project Owner
- **Scope / Concern:** Public contract compatibility of `maatify/php-event-logging` before its first versioned release
- **Canonical Contract / Current Owner:** `EVENT_LOGGING_PACKAGE_REFERENCE.md` for the current contract; the pinned Public Contract Evolution Standard for evolution rules

## Context

`maatify/php-event-logging` has never published a SemVer version, RC or Stable. Packagist exposes only development branches under this name. The earlier `maatify/event-logging` `v1.0.0` is a release of a different Composer package.

Repository documents treated the surface of that legacy release as a protected compatibility baseline for this package. The full standards review found confirmed defects and standards violations whose correct fixes change constructors, hydration, serialization, validation, exceptions, or source locations.

## Decision

The Owner states that nobody uses this package yet and that it has no release, so breaking its contracts is allowed.

1. Until the first versioned release of `maatify/php-event-logging`, including an RC, its public contracts may change or be removed when that gives the correct design. No compatibility layer or deprecation period is required.
2. The surface of `maatify/event-logging` `v1.0.0` is historical evidence for this package. It is not a compatibility target.
3. The standards review findings may be fixed in Runtime now, in phases, before the full `KEEP / REMOVE / REPLACE` matrix is complete.

## Rationale

Carrying known defects or transitional shapes into the first versioned contract would make them permanent commitments. Changing them before that release costs no known consumer anything.

## Consequences

- Every breaking change is still intentional, tested, and listed in `CHANGELOG.md`.
- The six-domain isolation, AuthoritativeAudit fail-closed behavior, and the Recorder-level fail-open behavior of the other five domains are unchanged by this decision.
- `maatify/event-logging` `v1.0.0` stays published and unchanged. Nobody is moved to this package automatically.
- This decision does not waive a support commitment that is proven to exist already.
- Work outside the standards review fixes still needs the classification matrix.
- The absence of users is the Owner's statement. Host repositories were not searched.
- This freedom ends at the first versioned release. That release still needs the evidence and explicit Owner approval required by Public Contract Evolution §3.4.
- This decision does not authorize a merge, tag, RC, or release.
