# Changelog

All notable changes to `maatify/php-event-logging` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- Added Admin Query public API with package-owned request/result DTOs and MySQL repository for all six domains (DeliveryOperations, DiagnosticsTelemetry, AuthoritativeAudit, AuditTrail, BehaviorTrace, SecuritySignals).
- Added `maatify/php-persistence` for deterministic offset pagination mechanics.
- Added `read()` and `{Domain}CursorDTO` to AuthoritativeAudit, AuditTrail, SecuritySignals and DeliveryOperations. It returns events oldest first from a saved position. A host that implements `{Domain}QueryInterface` must add the method.
- Added `Common\RequestContext` and `withRequestContext()` on the provider and the five fail-open recorders. The host gives the correlation ID, request ID, route, IP address, user agent and referrer once, and each event takes the values that it leaves out.
- Added a `{Domain}Reader` for each domain with `paginate()`, `find()` and `read()`, `Facade\EventReadingProvider` with all six, and `createReader()` on the provider factory and the domain factories. Reading needs only a `PDO` connection. `EventLoggingBindings` now also covers the reading provider, the readers and the Admin Query interfaces.
- Added `AuthoritativeAuditOutboxWorker`, which copies AuthoritativeAudit events from the outbox to the log, so they can be read. Create it with `AuthoritativeAuditFactory::createOutboxWorker()`, or take it from `EventLoggingBindings` with one connection and 10 attempts, and run it regularly. The recorder now also writes to the new table `maa_event_logging_authoritative_audit_pending`, so create this table before you record. A host that implements `AuthoritativeAuditOutboxWriterInterface` itself must add the event ID and time to this table in the same transaction, or the worker never copies the event. Events that are already in the outbox are not copied by themselves. Add them with the [statement for this](docs/architecture/AUTHORITATIVE_AUDIT_PIPELINE.md#maintenance), and follow the rules that the document gives for it.
- Added the column `risk_level` to `maa_event_logging_authoritative_audit_log`, and `riskLevel` to `AuthoritativeAuditViewDTO` after `targetId`. A host that fills the log itself must stop doing so and use the worker. To keep an existing log table, run `ALTER TABLE maa_event_logging_authoritative_audit_log ADD COLUMN risk_level VARCHAR(16) NOT NULL COMMENT 'Risk classification of the event.' AFTER target_id`, and then, while nothing records events, `UPDATE maa_event_logging_authoritative_audit_log l JOIN maa_event_logging_authoritative_audit_outbox o ON o.event_id = l.event_id SET l.risk_level = o.risk_level`. You can also empty the log, add its events to the pending table with the [same statement](docs/architecture/AUTHORITATIVE_AUDIT_PIPELINE.md#maintenance), and let the worker fill it again.
- Added reports to all six domains: `summarize()` and `trend()` on every `{Domain}Reader` count events, find the most frequent values, and return a number for each hour, day, week or month in the time zone of the host. DiagnosticsTelemetry also returns the average and longest duration of each event key. DeliveryOperations counts events and not messages. The constructor of a reader takes the `{Domain}ReportInterface` as its third argument, so a host that constructs a reader itself must add it, such as `new AuditTrailReportMysqlRepository($pdo)`. A container that uses `EventLoggingBindings` needs the new `{Domain}ReportInterface` entry of each domain.
- Added `AuditTrailArchiver` and `BehaviorTraceArchiver`, which move old events of their domain to an optional archive table, `maa_event_logging_audit_trail_archive` or `maa_event_logging_behavior_trace_archive`, and permanently delete events when the host asks for it. Create one with `createArchiver()` of the domain's factory, or take it from `EventLoggingBindings`. `createReader($pdo, includeArchive: true)` of the same factory reads both tables as one. To archive, create the new table from its file in the [schema index](schema/README.md). A host that does not archive has nothing to do.
- Added `llms.txt`, an entry point for AI consumers of the package.
- Added optional pure-PHP DI binding helper for host applications that want convenience container wiring without a mandatory DI dependency.

### Changed
- The license text is that of the other proprietary Maatify libraries. Maatify Ltd. is the holder, written authorization is required before use, and the license is issued at no charge.
- The contact address is now `support@maatify.dev`.
- Moved `maatify/php-event-logging` to Proprietary licensing for the pre-stable successor package line (the historical `maatify/event-logging v1.0.0` record remains historical and is not rewritten).
- Replaced the abandoned `maatify/persistence` dependency with `maatify/php-persistence` `^1.1`. The `getPrevious()` type of wrapped pagination failures changes accordingly.
- Reorganized `src/` into the Multi Capability topology. This move changed no class names, and old namespaces have no aliases:
  - `{Domain}\Contract\*` moved to `{Domain}\Repository\*`, and policy interfaces to `{Domain}\Service\*`.
  - `{Domain}\Recorder\*` moved to `{Domain}\Service\*`.
  - `{Domain}\Infrastructure\Mysql\*` moved to `{Domain}\Repository\Mysql\*`, with internal mappers and builders in `Mapper` and `Builder`.
  - Query, Admin Query request and cursor DTOs moved from `{Domain}\DTO\*` to `{Domain}\Criteria\*`.
  - `Factory\{Domain}Factory` moved to `{Domain}\Factory\{Domain}Factory`.
  - `Provider\EventLoggingProvider` moved to `Facade\`, `Provider\EventLoggingProviderFactory` to `Factory\`, and `Bootstrap\EventLoggingBindings` to `Adapter\`.
- The interface that stores events has one name and one method in the five fail-open domains:
  - In `AuditTrail`, `SecuritySignals`, `DiagnosticsTelemetry` and `DeliveryOperations`, `{Domain}LoggerInterface` is now `{Domain}WriterInterface`, and `{Domain}LoggerMysqlRepository` is now `{Domain}WriterMysqlRepository`. The old names have no aliases.
  - In `DeliveryOperations`, the method `log()` is now `write()`.
  - The constructor parameter `$logger` of the `AuditTrail` and `SecuritySignals` recorders is now `$writer`, which matters for named arguments.
- Only the default policies and the recorders can be extended. These 21 classes are now `final`; to replace storage or reading, implement the interface in `{Domain}\Repository`:
  - the MySQL writers and the storage exceptions of all six domains;
  - the MySQL cursor query repositories of `AuditTrail`, `BehaviorTrace` and `DiagnosticsTelemetry`;
  - `{Domain}AdminQueryInvalidArgumentException` and `{Domain}AdminQueryExecutionException` of `AuditTrail`, `SecuritySignals` and `BehaviorTrace`.
- Moved the SQL schema files from `src/{Domain}/Database/` to the package-root `schema/` directory. The move changed no file name and no table definition.
- Excluded `AGENTS.md`, the pinned engineering standards, GitHub configuration and local development files from distributed archives.
- The examples run on their own, take their connection from `DB_DSN`, `DB_USER` and `DB_PASSWORD`, and exit with an error when a step fails.
- Rewrote the Package Reference as one complete contract without repeated sections.
- Replaced the integration guides, the examples plan and the domain READMEs with one Usage Guide, `docs/guides/USAGE_GUIDE.md`.
- Documented the contract of every class, interface and enum in `src/`, and corrected `@throws`: the package raises the Admin Query argument exceptions only in the request DTO constructors, not in `paginate()`.
- Declared `ext-mbstring`, which the Recorders already used. `maatify/php-persistence` also requires `ext-pdo_mysql`.
- The minimum supported version is MySQL 8.0, and CI tests 8.0 and 8.4.
- Raised the minimum supported PHP contract from `^8.2` to `^8.4` and aligned the Composer platform baseline and CI matrix.
- Extracted domain-specific shared internal row hydration mappers, while preserving primitive `find()` and `read()` behavior.
- Corrected primitive `find()` cursor placeholders for native PDO prepared statements without changing cursor semantics in affected domains.
- Polished Composer metadata (`composer.json`) to accurately reflect package scope, requirements, and dependencies.
- Replaced the local `SystemClock` implementation with a direct dependency on `maatify/shared-common` `ClockInterface`.
- Enforced path-safe referrer sanitization in the AuditTrail domain.
- Enforced structural metadata sanitization before persistence in the five non-authoritative domains.
- Dates are stored, filtered and compared in UTC in every domain, whatever timezone the host clock or query uses.
- DTO dates serialize as ISO 8601 with microseconds instead of `DATE_ATOM`.
- Commands and query DTOs throw `{Domain}InvalidArgumentException` instead of the native `InvalidArgumentException`. A query DTO with only one of the two cursor values is now rejected.
- The IDs of actors, entities, subjects and targets are text, so that a host can use UUIDs and other text IDs:
  - Recorders, commands and filters accept an integer or text of 1 to 64 visible ASCII characters. IDs are compared exactly, including letter case.
  - `find()` queries now reject an invalid ID. An integer below 1 used to find nothing.
  - Commands and record, view and query objects hold the ID as text, also in JSON: `123` became `"123"`. A custom writer receives text.
  - A subclass of a recorder that overrides `record()` must accept `int|string|null` for the IDs. Otherwise PHP does not load it.
  - The columns are `VARCHAR(64) COLLATE utf8mb4_bin` instead of `BIGINT`. A host that already created the tables must change every such column with `ALTER TABLE … MODIFY` and the full column definition from `schema/`, because `MODIFY` drops what it does not repeat, such as the comment. For example: `ALTER TABLE maa_event_logging_audit_trail MODIFY actor_id VARCHAR(64) COLLATE utf8mb4_bin NULL COMMENT 'Host-provided actor identifier; no foreign key.'`. The columns are:
    - `actor_id` in all tables, which include the outbox and the log of `AuthoritativeAudit` but not its pending table;
    - `target_id` in that outbox and log, and in `DeliveryOperations`;
    - `entity_id` in `AuditTrail` and `BehaviorTrace`;
    - `subject_id` in `AuditTrail`.
- `record()` and the command constructors have one argument order in every domain: what happened, the actor, the entity or target, the subject, the metadata or payload, the request data, and then the other fields. Named arguments keep working. Check every positional call, because PHP does not report each wrong place:
  - `AuthoritativeAudit`: `riskLevel` and the actor now come before the target.
  - `AuditTrail`: the referrer fields moved to the end.
  - `BehaviorTrace`, `DiagnosticsTelemetry` and `DeliveryOperations`: `metadata` now comes directly before `correlationId`. In `DeliveryOperations`, the dates moved behind `requestId`.
  - `SecuritySignals`: the order is the same, and `actorId` is now optional.
- The database connection must use strict SQL mode. Without it, MySQL can change a value that does not fit its column and store it without an error.
- Cursor and Admin Query dates whose UTC year is below 0 or above 9999 are rejected. With native prepared statements they used to return an empty or wrong result without an error, and with emulated ones a storage exception.
- `AuthoritativeAudit` rejects unknown risk levels and unusable actor types. It no longer removes spaces around them, so a risk level with spaces is rejected and an actor type keeps them.
- Hydration raises the domain storage exception for a missing required value, an integer that PHP cannot represent, or a date that does not exist, instead of inventing or coercing it. JSON lists are returned instead of `null`.
- `BehaviorTrace` and `DiagnosticsTelemetry` use separate types for the event to store and the stored event:
  - `{Domain}RecordDTO` and `{Domain}ViewDTO` replace `{Domain}EventDTO` and `{Domain}ContextDTO`. Both are flat: read `$event->occurredAt` instead of `$event->context->occurredAt`. In JSON, the fields under `context` moved to the top level.
  - A custom writer receives `{Domain}RecordDTO`, which has no `id`. Its actor type is text, and in `DiagnosticsTelemetry` also its severity.
  - `find()`, `read()` and `paginate()` return the stored actor type and severity as text, without applying the policy. A severity stored as `notice` is returned as `notice` and no longer as `NOTICE`.
  - The cursor and Admin Query repositories no longer accept a policy. Remove that argument. The policy interfaces are unchanged and apply only to recording.
- Storage exceptions use the `MAATIFY_ERROR` code instead of `DATABASE_CONNECTION_FAILED`, and their `defaultErrorCode()` is now `protected`. Call `getErrorCode()` instead.
- `DiagnosticsTelemetry` stores missing or empty metadata as `{}` instead of SQL `NULL`, so it is returned as an empty array, as in the other fail-open domains.
- `AuthoritativeAudit` throws `AuthoritativeAuditStorageException` when an object in the payload throws while it is encoded. The original exception used to reach the caller unchanged. The default policy rejects a payload with more than 100 nested levels, which includes an array that contains itself.
- `metadata` of `AuditTrailRecordDTO`, `SecuritySignalRecordDTO`, `BehaviorTraceRecordDTO`, `DiagnosticsTelemetryRecordDTO` and `DeliveryOperationRecordDTO` is JSON text instead of an array, and never null. A custom writer stores it as it is. The metadata that a host records and reads stays an array.
- `MetadataSanitizer::sanitize()` throws `JsonException` for more than 100 nested levels or 100,000 values. The recorders therefore replace metadata with more than 100,000 values in its arrays and report it, even when a custom policy allows its size.
- `actorType` of `SecuritySignalsViewDTO`, and `actorType` and `targetType` of `AuthoritativeAuditViewDTO`, are no longer nullable. They were never null in a returned event.
- A negative `DiagnosticsTelemetry` duration is recorded as null instead of 0, and a blank `SecuritySignals` severity, which is recorded as `INFO`, is reported to the fallback logger.
- The default policies of `AuditTrail` and `SecuritySignals` keep an actor type that the package does not list, in upper case, instead of recording it as `ANONYMOUS`. `SecuritySignals` also keeps an unlisted severity such as `HIGH` instead of recording it as `INFO`.
- The reports to the fallback logger describe a failure by `exception_class`, `exception_code`, `sqlstate` and `driver_code`. The context keys `exception` and `error`, which held the message of the exception, and `trace` in `DeliveryOperations` are gone. Every report also has the `request_id` and `correlation_id` of the event, when it has them. When `record()` rejects an event, `reason` says why.
- `$sensitiveKeys` of `MetadataSanitizer::sanitize()`, `UrlSanitizer::sanitize()` and `UrlSanitizer::sanitizePath()` is null by default. A given list replaces every default rule, as before.
- `EventLoggingBindings` propagates a container failure while resolving a registered logger instead of ignoring it.

### Fixed
- One AuthoritativeAudit event with a payload above `sort_buffer_size` of the server, 256 KB by default, no longer makes `find()`, `read()` and `paginate()` fail for every event.
- Storage failures are detected under every PDO error mode, not only `ERRMODE_EXCEPTION`. This includes a fetch that fails part-way, which used to look like the end of the result.
- `AuditTrail` `paginate()` reports an invalid stored row as `AuditTrailStorageException` instead of an internal exception.
- In the five non-authoritative domains, text longer than its column or with invalid UTF-8 no longer loses the event. This includes a `DiagnosticsTelemetry` severity under the default policy.
- `AuthoritativeAudit` cuts long text by UTF-8 characters whatever the host's default encoding is. Invalid UTF-8 that remains after the cut is still rejected by MySQL in strict SQL mode.
- Metadata with more than 100 nested levels, metadata that contains itself, and metadata with an object that throws while it is encoded no longer lose the event. They are replaced with an error marker and reported. Metadata is encoded only once, so what was checked is what is stored.
- A `DiagnosticsTelemetry` duration above its column is recorded as null and no longer loses the event.
- Invalid UTF-8 is replaced with `?` whatever `mb_substitute_character()` the host has set.
- The `SecuritySignals` warning about a replaced severity reports the severity as it is stored, also when a custom policy returns one that is too long.
- When an `AuditTrail` report contains the event key, the key is cut and repaired like the stored one.
- `MetadataSanitizer::sanitize()` no longer changes variables of the host that the array refers to.
- The default policies of `BehaviorTrace` and `DiagnosticsTelemetry` replace an unsupported multibyte character in an actor type with one `_` instead of one per byte.
- `DeliveryOperations` rejects a metadata filter path that ends with a newline.
- A failing fallback logger no longer drops an event whose metadata was rejected.
- `DeliveryOperations` metadata filters accept keys that start with a digit.
- In `AuditTrail` `find()` and in `read()` of `BehaviorTrace` and `DiagnosticsTelemetry`, a limit below 1 now becomes 1. A negative limit used to produce invalid SQL, and 0 used to return no events.
- `UrlSanitizer::sanitize()` redacts nested keys, credentials, and URLs it cannot parse, and drops fragments. It finds a custom sensitive part that contains a dot, and no longer renames keys or loses repeated or numerous parameters. A key also matches with `_` in place of every dot, space and `[`, and the parameters are always joined with `&`.
- `composer.json` declares `ext-pdo_mysql`, which was required only through a dependency before, and accepts `maatify/exceptions` from 1.0.

### Removed
- Removed `createWriter()` and `createLogger()` from the six domain factories. To build a writer alone, call the constructor of its MySQL class, for example `new BehaviorTraceWriterMysqlRepository($pdo)`. `{Domain}Factory::create()` is unchanged.
- Removed an earlier pagination wrapper that no version ever contained. Admin Query replaces it.

### Security
- One-time codes and session secrets are recognized by the name of their key, such as `otp` or `session_id`. The five fail-open domains redact them, `UrlSanitizer` redacts them in queries and paths, and the default policy of `AuthoritativeAudit` rejects the payload.
- The reports to the fallback logger no longer contain messages or traces of exceptions, which can include values of the event.
- Added `SECURITY.md` for explicit security policies and vulnerability reporting guidelines.

## Predecessor: `maatify/event-logging` 1.0.0 - 2026-07-09

This is the history of the [earlier package]. It is not a version of `maatify/php-event-logging`.

### Summary
Initial stable release of `maatify/event-logging` under the strictly isolated `Maatify\EventLogging\` namespace. This is a framework-agnostic standalone Composer package with explicit dependencies (e.g., `ext-json`, `ext-pdo`, `psr/log`, `maatify/shared-common`, `maatify/exceptions`) and is intentionally not "dependency-free".

### Added
- Six rigorously isolated event logging domains: `AuthoritativeAudit`, `AuditTrail`, `SecuritySignals`, `BehaviorTrace`, `DiagnosticsTelemetry`, and `DeliveryOperations`.
- Domain-owned MySQL persistence using explicit PDO instances.
- Domain-specific recording models utilizing structured commands, recorders, and internal write DTO transfers.
- Primitive, deterministic read and query support via cursor-based MySQL query repositories, query DTOs, and view DTOs.
- Clear factory (`src/Factory/`) and provider (`src/Provider/`) layers for seamless, optional, framework-agnostic host application wiring.

### Changed
- Enforced strict alignment with Maatify core architecture, integrating `SystemMaatifyException` from `maatify/exceptions` for storage-related failures.
- Adopted `ClockInterface` exclusively from `maatify/shared-common` in place of internal implementations.

### Security
- Preserved AuthoritativeAudit fail-closed behavior, ensuring storage failures are surfaced instead of being swallowed or redirected to PSR-3 fallback logging.
- Structured non-authoritative domains to fail-open securely at the recorder boundary, with optional PSR-3 fallback logging capabilities.

### Validation
- Banned direct use of `RuntimeException` for storage/read/query exceptions, replacing them with strongly typed domain or system-level exceptions.

### Guarantees
- Supports MySQL-backed repositories only; SQLite is explicitly unsupported and must not be presented as a compatible runtime.
- Completely devoid of generic tables (e.g., `logs`, `event_logs`).
- Operates entirely free of framework-specific bindings and isolated from host application namespaces.
- Contains absolutely zero UI components, admin controllers, route handling, permissions logic, or generic analytics inside the package boundary.

[earlier package]: https://github.com/Maatify/event-logging/releases/tag/v1.0.0
