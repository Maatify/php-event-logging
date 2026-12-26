# Logging Architecture

This document owns the internal design rules of the six logging domains: which part does what, how the parts are constructed, and where a failure stops. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) owns the public contract.

## Flow

```text
Host code
  → Recorder      coordinates one event
      → Policy    normalizes and checks values
  → Writer        stores one prepared DTO
  → MySQL         the tables of that domain
```

Reading does not pass through the recorder. Each domain has its own [cursor reads](PRIMITIVE_READ_QUERY_SUPPORT_DESIGN.md), [Admin Query](ADMIN_QUERY_API_ARCHITECTURE.md) and [reports](ADMIN_QUERY_API_ARCHITECTURE.md#reports). In AuthoritativeAudit, the [outbox worker](AUTHORITATIVE_AUDIT_PIPELINE.md) first copies the events to the table that is read. The `{Domain}Reader` offers all of them in one object. It only passes calls on and has no query of its own.

## Responsibilities

| Part | Does | Must not |
|---|---|---|
| Recorder | Accept the event, assign its ID and time, apply the policy, build the DTO, call the writer and decide what a failure means | Contain SQL |
| Policy | Normalize and check the values that its domain's interface names | Access storage, have side effects or decide what a failure means |
| Writer, query and report repository | Run SQL, map rows and throw the domain's exceptions | Apply write policy, hide a failure or log anything |
| Outbox worker | Copy AuthoritativeAudit events to the log, count failed attempts, and set an event aside | Change the outbox, contain SQL or schedule itself |
| Archiver | Move old events of its domain to the archive table, or delete them permanently, when the host asks for it | Choose the age of the events, contain SQL or schedule itself |
| Host | Choose the domain, supply the connection, clock and identifiers, own the transaction and present the results | Query the package's tables instead of using its read contracts, except for the [maintenance of the pending table](AUTHORITATIVE_AUDIT_PIPELINE.md#maintenance) |

- Time comes only from the injected `ClockInterface` of `maatify/shared-common`. The package has no clock or clock interface of its own, and no alias for one, so that this contract has a single source.
- Dependencies come through constructors. The package uses no static or globally located logger.
- Calling a recorder does not send messages, check permissions or run business rules. Those belong to the host.
- Named data crosses these boundaries as commands and DTOs, and the data of a request as a `RequestContext`. Only metadata and the AuthoritativeAudit payload are free arrays. The five fail-open recorders redact and check the metadata, and pass it to the writer as JSON text.
- Every public exception class of the package belongs to one domain, carries its name and extends a base class of `maatify/exceptions`: `InvalidArgumentMaatifyException` for invalid input, and `SystemMaatifyException` for storage and pagination failures. Named constructors are used where they make the cause clearer.

## Construction

The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#5-construction) lists the entry points. All of them are optional: the host can always construct a recorder or a reader from its parts. Their design follows these rules:

- **Factories.** Each domain has its own factory. It receives every dependency as an argument and returns the recorder or the reader of that domain, in AuthoritativeAudit also the outbox worker, and in AuditTrail and BehaviorTrace also the archiver, never a common type that would hide the domain.
- **Fallback logger.** Only the factories of the five fail-open domains accept a PSR-3 logger. The AuthoritativeAudit factory accepts none, because a logger must not weaken its failure behavior. Only a logger that is explicitly documented as diagnostic could be added there, and the failure would still have to reach the caller. The provider factory and the container definitions never pass it one.
- **Providers.** `EventLoggingProvider` has one typed accessor for each recorder, and `EventReadingProvider` one for each reader. They are separate, so that code that records gets no access to stored events. [EL-DEC-016](../decisions/EL-DEC-016-EVENT-READERS.md) records this. Each is a plain class that implements no framework's service provider interface. Neither has a method that records, reads, routes or takes a domain name, and there must be no manager class that does. An interface for a provider may be added later if it stays independent of frameworks.
- **Container definitions.** `EventLoggingBindings` is a convenience for the host's container and never a required step. It must not bring in a framework or a container package, and it follows the same rules as the provider factory.

Outside the package, the host creates the connection, chooses the clock, reads its own configuration, sets up its container and writes any service provider or bundle that its framework needs. The package assumes nothing about the host except a `PDO` connection and the standard interfaces.

## Isolation

- A domain never writes to another domain's tables and never calls another domain's recorder or writer.
- Shared code in `Common/` holds only mechanics that have the same meaning everywhere, such as cutting text, one shared input type, `RequestContext`, the counts and time periods of [reports](ADMIN_QUERY_API_ARCHITECTURE.md#reports), and the moving of events to an [archive](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#archiving-and-retention) with its result. A rule of one domain does not belong there.
- `RequestContext` holds request data that the host gives once for several events. Each fail-open recorder takes only the values that its domain stores, and AuthoritativeAudit takes none. [EL-DEC-015](../decisions/EL-DEC-015-REQUEST-CONTEXT.md) records why.
- Apart from that input, those counts and that result, there is no generic logger, recorder, DTO, repository, table or query, and no method that selects a domain by name. A shared entry point would hide the differences in failure behavior.

## Where a failure stops

Storage code always throws, in every domain. When an event is recorded, only the recorder decides what the failure means:

- **AuthoritativeAudit** lets it reach the caller, because an audited change must not happen without its record.
- **The other five recorders** catch every `Throwable` and return normally, because a logging problem must not interrupt the host.

The [outbox worker](AUTHORITATIVE_AUDIT_PIPELINE.md) runs after recording. It counts a failure that belongs to one event and continues, and lets every other failure reach the caller. An archiver lets every failure reach the caller, also in a fail-open domain, because the host runs it as a job of its own.

Two rules protect the fail-open recorders:

- Reporting a failure never calls a recorder or a writer, so one failure cannot cause an endless loop.
- Only the optional PSR-3 logger receives the report. There is no hidden second channel.

The report must be safe to log. The message and the trace of an exception can contain values of the event, so a recorder does not put them in a report, and never passes on the exception object, which a logger would format with both. It passes the exception to the shared reporter, which alone decides what is reported about it: the class and the codes, as [EL-DEC-009](../decisions/EL-DEC-009-FIRST-RELEASE-SCOPE.md) and [EL-DEC-010](../decisions/EL-DEC-010-FAILURE-REPORT-CONTENT.md) decided. The only message that a report contains is the fixed text of the package's own command when it rejects an event, as [EL-DEC-011](../decisions/EL-DEC-011-REASON-OF-A-REJECTED-EVENT.md) decided. The Package Reference lists the [exact keys](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#7-failure-behavior).

Reading has no fail-open mode. The one tolerated defect is corrupt JSON in a stored metadata field: the field becomes null and the event is still returned. The Package Reference lists the [exact rules](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#10-stored-events).
