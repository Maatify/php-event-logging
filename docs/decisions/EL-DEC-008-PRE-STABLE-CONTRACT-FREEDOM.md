# EL-DEC-008: Contract freedom until the first Stable release

- **Decision ID:** EL-DEC-008
- **Status:** ACTIVE
- **Date:** 2026-12-25
- **Decision Authority:** Project Owner
- **Supersedes:** EL-DEC-001
- **Scope / Concern:** Public contract compatibility of `maatify/php-event-logging` before its first Stable release
- **Canonical Contract / Current Owner:** `EVENT_LOGGING_PACKAGE_REFERENCE.md` for the current contract; the pinned Public Contract Evolution Standard for evolution rules

## Context

[EL-DEC-001](EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md) let contracts change only until the first versioned release, and it counted an RC as one. The Owner has now stated that contracts may also break during the RC versions, whether it is the first RC or a later one, and that compatibility matters only from Stable.

The Public Contract Evolution Standard §3.2 leaves the guarantee of an RC to the owner of the release, who must declare it. This record is that declaration.

## Decision

1. Until the first Stable release of `maatify/php-event-logging`, any public contract may change or be removed, including one that an RC has published. An RC gives no compatibility guarantee.
2. Such a change needs no compatibility layer, no deprecation period, and no search for consumers or migration of them.
3. The surface of `maatify/event-logging` `v1.0.0` is historical evidence for this package. It is not a compatibility target.
4. The first Stable release sets the contract that the package protects from then on.

## Rationale

An RC exists to find what is still wrong. If it froze the contract, a defect found in it would become a permanent commitment.

## Consequences

- Every breaking change is still intentional, classified, tested and listed in `CHANGELOG.md`, between two RC versions as well.
- The documentation of an RC must say that its contracts can still change.
- The isolation of the six domains, the fail-closed behavior of AuthoritativeAudit and the fail-open behavior of the other five recorders are not affected.
- The conditions that must be met before the first release, RC included, stay as they are.
- `maatify/event-logging` `v1.0.0` stays published and unchanged.
- The first versioned release still needs the evidence and the explicit Owner approval of Public Contract Evolution §3.4.
- This decision does not authorize a merge, a tag, an RC or a release.
