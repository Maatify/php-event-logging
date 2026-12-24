# EL-DEC-005: Separate types for stored and returned events

- **Decision ID:** EL-DEC-005
- **Status:** ACTIVE
- **Date:** 2026-12-24
- **Decision Authority:** Project Owner
- **Scope / Concern:** The event types and the reading contract of BehaviorTrace and DiagnosticsTelemetry
- **Canonical Contract / Current Owner:** `EVENT_LOGGING_PACKAGE_REFERENCE.md` for the contract. It describes the current behavior until the change is implemented

## Context

BehaviorTrace and DiagnosticsTelemetry use one type, `{Domain}EventDTO`, both to store an event and to return it. The other four domains have separate types. This has two effects:

- The recorder must invent the ID 0, because an event has no database ID before it is stored.
- Reading passes the stored actor type, and in DiagnosticsTelemetry also the severity, through the write policy. The returned value can therefore differ from the stored one: a severity stored as `notice` is returned as `NOTICE`.

The second effect was approved with the Admin Query contract of these domains, so it is an approved rule and not a defect. This decision changes that rule.

## Decision

1. **Storing.** `{Domain}RecordDTO` holds the event to store, without an ID. The writer interface accepts it.
2. **Reading.** Each returned event is a `{Domain}ViewDTO`. It has the stored actor type as text, and in DiagnosticsTelemetry also the stored severity. The return types of the methods do not change:
   - `find()` returns an `array` and `read()` an `iterable`, now of `{Domain}ViewDTO`.
   - `paginate()` returns `{Domain}AdminPageResultDTO` with the same page fields. Only the type of its `items` changes.

   Reading uses no policy, so the query repositories and row mappers lose their policy parameter.
3. **Shape.** `{Domain}ViewDTO` is flat, as in the other four domains. `{Domain}EventDTO` and `{Domain}ContextDTO` are removed.
4. **Policies.** The policy methods keep their signatures and still return objects. Only the duty to accept their own stored results ends.
5. **`read()` stays** in these two domains, with its direction, cursor, default limit and lazy reading. Only the type of the event it returns changes.

## Rationale

- A log must show what was stored. The rules of the write policy can change later, or differ between two hosts, and must not change old events.
- One shape for all six domains is easier to use and leaves two public types fewer.
- `read()` continues forward from a saved position, which `find()` cannot do.

Rejected alternatives:

- **Separating only the stored type.** It is the smallest change, but reading would still change stored values.
- **A returned event with a nested `context`.** It keeps the shape of the JSON, but the two domains would stay different without a recorded reason.
- **Policies that return text.** It would break every custom policy without solving either problem.

## Consequences

- Host code that uses `$event->context->occurredAt` must use `$event->occurredAt`. In the JSON of an event, the fields under `context` move to the top level.
- A custom writer must accept the new type. A custom policy keeps working, but is no longer called during reading, and its exceptions can no longer come from there.
- The recording rules do not change: normalization by the policy, validation, text limits, metadata redaction and size limit, fail-open behavior, and the stored columns and values.
- The change is one pull request for code, tests and documentation. It also updates the rules "One row mapper", "Small constructors" and "Visible failures" in the [Admin Query architecture](../architecture/ADMIN_QUERY_API_ARCHITECTURE.md) and "Visible failures" in the [cursor read design](../architecture/PRIMITIVE_READ_QUERY_SUPPORT_DESIGN.md).
- Adding `read()` to other domains, extending it or removing it needs a separate decision.
