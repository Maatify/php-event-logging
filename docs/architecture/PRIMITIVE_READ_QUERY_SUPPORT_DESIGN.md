# Cursor Read Design

This document explains the design of cursor reads, the way to read events in sequence. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#8-cursor-reads) owns the contract: the filters, the order, the cursor and what a traversal guarantees. Pages with totals belong to [Admin Query](ADMIN_QUERY_API_ARCHITECTURE.md), which has separate interfaces and rules.

Cursor reads first shipped in the legacy package `maatify/event-logging` `v1.0.0`. That release is not a compatibility target. [EL-DEC-008](../decisions/EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md) allows this contract to change until the first Stable release.

## Design rules

**Independent of Admin Query.** Cursor reads serve sequential processing, exports and migrations. Admin Query does not replace them, so its existence is no reason to remove them.

**One contract for each domain.** Every domain must have its own query interface, its own query DTO with the filters it allows, and its own type for the returned events. The `{Domain}Reader` of a domain passes calls to these interfaces and changes nothing in them. There must be no reader that several domains share, no generic query repository and no query across domains.

**Only filters that the schema supports.** A domain offers a filter only for a column that it stores. AuthoritativeAudit has no request ID filter, because its tables have no such column.

**One cursor shape for `find()`.** Every query DTO must have `cursorOccurredAt`, `cursorId` and `limit`, and the limit must default to 50. The cursor is a position and not a page number, so a large table can be read without growing offsets.

**No shared paginator.** Cursor reads are ordinary queries of their domain and return plain events without page data. The keyset paginator of `maatify/php-persistence` does not fit them: it orders only by an ascending integer ID, while these reads order by time and then ID.

**One stable order.** `find()` must order by `occurred_at DESC, id DESC` in every domain. The ID separates events with the same time. `read()` uses the opposite direction, with the same tie-breaker.

**`read()` in every domain.** It continues forward from a saved position, which `find()` cannot do. It has no filters. [EL-DEC-013](../decisions/EL-DEC-013-READ-IN-ALL-DOMAINS.md) records this.

**Visible failures.** Fail-open behavior belongs to the recorder, never to reading:

- A database failure or an invalid stored row must become the storage exception of the domain and keep the original as its previous exception. A repository must not hide either one.
- An invalid query throws the domain's invalid argument exception.
- Reading must not call the policy. An event is returned as it was stored, as [EL-DEC-005](../decisions/EL-DEC-005-STORED-AND-RETURNED-EVENTS.md) decides.

**Corrupt JSON does not hide an event.** A metadata field with corrupt JSON, or the `changes` field in AuthoritativeAudit, must become null, and the rest of the event must still be returned.
