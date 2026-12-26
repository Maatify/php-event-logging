# EL-DEC-015: Request data given once

- **Decision ID:** EL-DEC-015
- **Status:** ACTIVE
- **Date:** 2026-12-26
- **Decision Authority:** Project Owner
- **Scope / Concern:** How the events of one request share their request data
- **Canonical Contract / Current Owner:** [Package Reference §6](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#request-context)

## Context

Four domains take the same five request values with every event, AuditTrail also takes three referrer values, and DeliveryOperations takes two of the five. A host had to repeat them in every call, and a value that it forgot was missing from the event without a notice.

## Decision

1. `Common\RequestContext` holds the eight values. All of them are optional.
2. `withRequestContext()` of the provider and of the five fail-open recorders returns a copy that uses the context. The original does not change, and a new context replaces the old one as a whole.
3. A value of the event itself wins, one value at a time. The context supplies only what the event leaves out and its domain stores.
4. `record()`, `recordCommand()` and the failure reports use the context alike.
5. AuthoritativeAudit does not use it. Its correlation ID stays a required argument.
6. The actor is not part of the context. The host creates the context from its own request object.

This is part of the first release, in addition to the scope in [EL-DEC-009](EL-DEC-009-FIRST-RELEASE-SCOPE.md).

## Rationale

- A copy cannot carry the data of one request into another one when a process serves many requests. A setter could.
- If AuthoritativeAudit took the correlation ID from the context, a missing one would fail only at runtime and roll back the audited change. As a required argument, static analysis finds it.
- Actor types differ between the domains, and the actor can change during a request, such as at login.
- Only the host knows which proxies it trusts for the IP address.

## Consequences

- Existing calls, the schema and the stored values do not change.
- The domains share only this input. Their storage, policies and failure behavior stay separate, and the host still chooses the domain of each event.
- An event without the shared data needs the original provider or recorder, because null counts as left out.
- `EventLoggingBindings` does not use a context. A host that takes a recorder from its container calls `withRequestContext()` on it.
