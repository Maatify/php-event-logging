# EL-DEC-012: Host identifiers are text

- **Decision ID:** EL-DEC-012
- **Status:** ACTIVE
- **Date:** 2026-12-26
- **Decision Authority:** Project Owner
- **Scope / Concern:** Type of the actor, entity, subject and target IDs in all six domains
- **Canonical Contract / Current Owner:** [Package Reference §6](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#host-identifiers)

## Context

The IDs of actors, entities, subjects and targets come from the host, but the package stored them as integers. A host whose records have a UUID, a ULID or another text ID could not record it, and could not search for it. Changing the columns after the first Stable release would break the hosts that use them. [EL-DEC-008](EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md) allows the change now.

## Decision

1. The columns of these IDs are `VARCHAR(64)` with the collation `utf8mb4_bin`. Their indexes stay on the same columns.
2. The host can give an ID as an integer or as text. The package turns an integer into text.
3. An ID that is read, serialized or passed to a custom writer is always text or null.
4. IDs are compared exactly, including letter case. The package does not normalize them.
5. An integer below 1 is rejected, and so is text that does not have 1 to 64 visible ASCII characters. An ID is never cut.
6. The package's own row ID and the cursor stay integers.

This is part of the first release, in addition to the scope in [EL-DEC-009](EL-DEC-009-FIRST-RELEASE-SCOPE.md).

## Rationale

- Text holds every common kind of ID in one column and one filter.
- One type on the way out is simpler than a type that depends on the value.
- Some IDs differ only in letter case, and a shortened ID could point to another record.

## Alternatives not chosen

- **A second column for UUIDs.** It doubles the columns, indexes and filters, and supports no other kind of text ID.
- **The ID in the metadata.** Most domains have no filter for metadata, and such a search has no index.

## Consequences

- An ID that was given as `123` is returned as `"123"`, also in JSON.
- The indexes on these columns are larger than with integers.
- A host must always write the same ID in the same form, such as a UUID in lower case.
- Tables that were created before this change must be altered by the host.
