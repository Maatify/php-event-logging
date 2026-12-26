# EL-DEC-014: One argument order for `record()`

- **Decision ID:** EL-DEC-014
- **Status:** ACTIVE
- **Date:** 2026-12-26
- **Decision Authority:** Project Owner
- **Scope / Concern:** Order of the arguments of `record()` and of the command constructors in all six domains
- **Canonical Contract / Current Owner:** [Package Reference §6](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#argument-order)

## Context

The same argument had a different place in different domains. `metadata` came before the request data in two domains and at the end in three. The actor came before the target everywhere except in AuthoritativeAudit. A developer who used a second domain had to learn its order again.

## Decision

1. `record()` and the command constructor of a domain have the same arguments in the same order.
2. Every domain uses this order and leaves out what it does not have: what happened, the actor, the entity or target, the subject, the metadata or payload, the request data, and then the other fields of the domain.
3. The names of the arguments stay as they are, such as `eventKey`, `action` and `signalType`. They are also the names of columns and filters.
4. In SecuritySignals the actor ID is optional, as in the other domains where nothing required follows it.

This is part of the first release, in addition to the scope in [EL-DEC-009](EL-DEC-009-FIRST-RELEASE-SCOPE.md).

## Rationale

- What is learned in one domain applies to the others.
- Changing the order after the first Stable release would break the hosts. [EL-DEC-008](EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md) allows it now.

## Consequences

- Calls with named arguments keep working.
- Calls with positional arguments must be checked in every domain except SecuritySignals. PHP does not report every wrong place, because several arguments have the same type.
- A new argument goes to its place in this order. After the first Stable release, only the end is compatible.
- The schema, the stored values and the returned events do not change.
