# Logging Architecture

This document owns the internal design rules of the six logging domains: which part does what, and where a failure stops. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) owns the public contract.

## Flow

```text
Host code
  → Recorder      coordinates one event
      → Policy    normalizes and checks values
  → Writer        stores one prepared DTO
  → MySQL         the tables of that domain
```

Reading does not pass through the recorder. Each domain has its own [cursor reads](PRIMITIVE_READ_QUERY_SUPPORT_DESIGN.md) and its own [Admin Query](ADMIN_QUERY_API_ARCHITECTURE.md).

## Responsibilities

| Part | Does | Must not |
|---|---|---|
| Recorder | Accept the event, assign its ID and time, apply the policy, build the DTO, call the writer and decide what a failure means | Contain SQL |
| Policy | Normalize and check the values that its domain's interface names | Access storage, have side effects or decide what a failure means |
| Writer and query repository | Run SQL, map rows and throw the domain's exceptions | Apply write policy, hide a failure or log anything |
| Host | Choose the domain, supply the connection, clock and identifiers, own the transaction and present the results | Query the package's tables instead of using its read contracts, except in an [outbox worker](AUTHORITATIVE_AUDIT_PIPELINE.md#requirements-for-a-worker) |

- Time comes only from the injected `ClockInterface` of `maatify/shared-common`. The package has no clock or clock interface of its own, and no alias for one, so that this contract has a single source.
- Dependencies come through constructors. The package uses no static or globally located logger.
- Calling a recorder does not send messages, check permissions or run business rules. Those belong to the host.
- Named data crosses these boundaries as commands and DTOs. Only metadata and the AuthoritativeAudit payload are free arrays.
- Every storage exception extends `SystemMaatifyException` of `maatify/exceptions` and keeps the name of its domain.

## Isolation

- A domain never writes to another domain's tables and never calls another domain's recorder or writer.
- Shared code in `Common/` holds only mechanics that have the same meaning everywhere, such as cutting text. A rule of one domain does not belong there.
- There is no generic logger, recorder, DTO, repository, table or query, and no method that selects a domain by name. A shared entry point would hide the differences in failure behavior.
- Each domain could later become a package of its own without a redesign. This is a design constraint, not a plan; see [Deferred scope](DEFERRED_SCOPE.md#separate-packages).

## Where a failure stops

Storage code always throws, in every domain. Only the recorder decides what the failure means:

- **AuthoritativeAudit** lets it reach the caller, because an audited change must not happen without its record.
- **The other five recorders** catch every `Throwable` and return normally, because a logging problem must not interrupt the host.

Two rules protect the fail-open recorders:

- Reporting a failure never calls a recorder or a writer, so one failure cannot cause an endless loop.
- Only the optional PSR-3 logger receives the report. There is no hidden second channel.

The report must be safe to log. The current recorders do not fully meet this rule, because they pass on the message of the exception. [Issue #24](https://github.com/Maatify/php-event-logging/issues/24) tracks the pending decision about its content, which must be settled before the first release.

Reading has no fail-open mode. The one tolerated defect is corrupt JSON in a stored metadata field: the field becomes null and the event is still returned. The Package Reference lists the [exact rules](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#10-stored-events).
