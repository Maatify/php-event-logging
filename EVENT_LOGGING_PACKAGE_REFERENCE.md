# Event Logging Package Reference

This is the only canonical reference for the public API and behavior of `maatify/php-event-logging`. The [Usage Guide](docs/guides/USAGE_GUIDE.md) shows how to use it, and `composer.json` owns the package metadata and version constraints.

## 1. Package status

The package is in **Development / Pre-Stable**. Its name is registered on [Packagist](https://packagist.org/packages/maatify/php-event-logging), but no version has been published. Until the first Stable release, any contract may change or be removed, also between RC versions, as [EL-DEC-008](docs/decisions/EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md) states. `maatify/event-logging` `v1.0.0` is the package's predecessor and not a compatibility target.

The package is a framework-agnostic library. It records events in six separate logging domains, stores them in MySQL and reads them back. The host supplies the database connection, the clock, the identifiers and, optionally, a PSR-3 logger.

## 2. Runtime dependencies

`composer.json` declares the versions. Each dependency has one purpose here:

| Dependency | Purpose |
|---|---|
| `ext-json`, `ext-mbstring`, `ext-pdo`, `ext-pdo_mysql` | Metadata encoding, text limits in characters, access to MySQL |
| `maatify/exceptions` | Base classes of the package exceptions |
| `maatify/php-persistence` | Admin Query pagination |
| `maatify/shared-common` | `ClockInterface` and `SystemClock` |
| `psr/log` | The optional fallback logger |
| `ramsey/uuid` | Event IDs (UUID version 4) |

Classes of `maatify/php-persistence` do not appear in the public signatures of this package.

## 3. Public Runtime API inventory

### Source topology

```text
Source Topology: Multi Capability

Capabilities:
- AuthoritativeAudit
- AuditTrail
- SecuritySignals
- BehaviorTrace
- DiagnosticsTelemetry
- DeliveryOperations
```

[EL-DEC-002](docs/decisions/EL-DEC-002-MULTI-CAPABILITY-SOURCE-TOPOLOGY.md) records this choice. This document calls each capability a logging domain.

### Package-wide classes

| Class under `Maatify\EventLogging\` | Purpose |
|---|---|
| `Factory\EventLoggingProviderFactory` | Builds the two providers |
| `Facade\EventLoggingProvider` | Gives access to the six recorders |
| `Facade\EventReadingProvider` | Gives access to the six readers |
| `Adapter\EventLoggingBindings` | Optional container definitions |
| `Common\DTO\ActorCountDTO` | Number of events of one actor in a [report](#reports) |
| `Common\DTO\RetentionRunResultDTO` | Result of a run that [moves or deletes old events](#archiving-and-retention) |
| `Common\DTO\TrendPointDTO` | Number of events in one period of a trend |
| `Common\DTO\ValueCountDTO` | Number of events with one value in a report |
| `Common\Enum\TrendIntervalEnum` | Length of the periods of a trend |
| `Common\MetadataSanitizer` | Redacts array values by the name of their key |
| `Common\RequestContext` | Request data that several events share |
| `Common\UrlSanitizer` | Redacts credentials and sensitive values in URLs and paths |
| `Exception\EventLoggingExceptionInterface` | Implemented by every exception class of this package |

### Domain classes

Each domain has its own namespace, `Maatify\EventLogging\{Domain}\`.

#### AuthoritativeAudit

| Namespace | Public types |
|---|---|
| `Factory` | `AuthoritativeAuditFactory` |
| `Command` | `RecordAuthoritativeAuditCommand` |
| `Service` | `AuthoritativeAuditDefaultPolicy`, `AuthoritativeAuditOutboxWorker`, `AuthoritativeAuditPolicyInterface`, `AuthoritativeAuditReader`, `AuthoritativeAuditRecorder` |
| `Repository` | `AuthoritativeAuditAdminQueryInterface`, `AuthoritativeAuditOutboxWriterInterface`, `AuthoritativeAuditQueryInterface`, `AuthoritativeAuditReportInterface` |
| `Repository\Mysql` | `AuthoritativeAuditAdminQueryMysqlRepository`, `AuthoritativeAuditOutboxWriterMysqlRepository`, `AuthoritativeAuditQueryMysqlRepository`, `AuthoritativeAuditReportMysqlRepository` |
| `Criteria` | `AuthoritativeAuditAdminQueryRequestDTO`, `AuthoritativeAuditCursorDTO`, `AuthoritativeAuditQueryDTO` |
| `DTO` | `AuthoritativeAuditAdminPageResultDTO`, `AuthoritativeAuditOutboxRunResultDTO`, `AuthoritativeAuditOutboxStatusDTO`, `AuthoritativeAuditOutboxWriteDTO`, `AuthoritativeAuditSummaryDTO`, `AuthoritativeAuditViewDTO` |
| `Enum` | `AuthoritativeAuditActorTypeInterface`, `AuthoritativeAuditRiskLevelEnum` |
| `Exception` | `AuthoritativeAuditAdminQueryExecutionException`, `AuthoritativeAuditAdminQueryInvalidArgumentException`, `AuthoritativeAuditInvalidArgumentException`, `AuthoritativeAuditStorageException` |

#### AuditTrail

| Namespace | Public types |
|---|---|
| `Factory` | `AuditTrailFactory` |
| `Command` | `RecordAuditTrailCommand` |
| `Service` | `AuditTrailArchiver`, `AuditTrailDefaultPolicy`, `AuditTrailPolicyInterface`, `AuditTrailReader`, `AuditTrailRecorder` |
| `Repository` | `AuditTrailAdminQueryInterface`, `AuditTrailQueryInterface`, `AuditTrailReportInterface`, `AuditTrailWriterInterface` |
| `Repository\Mysql` | `AuditTrailAdminQueryMysqlRepository`, `AuditTrailQueryMysqlRepository`, `AuditTrailReportMysqlRepository`, `AuditTrailWriterMysqlRepository` |
| `Criteria` | `AuditTrailAdminQueryRequestDTO`, `AuditTrailCursorDTO`, `AuditTrailQueryDTO` |
| `DTO` | `AuditTrailAdminPageResultDTO`, `AuditTrailRecordDTO`, `AuditTrailSummaryDTO`, `AuditTrailViewDTO` |
| `Enum` | `AuditTrailActorTypeEnum` |
| `Exception` | `AuditTrailAdminQueryExecutionException`, `AuditTrailAdminQueryInvalidArgumentException`, `AuditTrailInvalidArgumentException`, `AuditTrailStorageException` |

#### SecuritySignals

| Namespace | Public types |
|---|---|
| `Factory` | `SecuritySignalsFactory` |
| `Command` | `RecordSecuritySignalCommand` |
| `Service` | `SecuritySignalsDefaultPolicy`, `SecuritySignalsPolicyInterface`, `SecuritySignalsReader`, `SecuritySignalsRecorder` |
| `Repository` | `SecuritySignalsAdminQueryInterface`, `SecuritySignalsQueryInterface`, `SecuritySignalsReportInterface`, `SecuritySignalsWriterInterface` |
| `Repository\Mysql` | `SecuritySignalsAdminQueryMysqlRepository`, `SecuritySignalsQueryMysqlRepository`, `SecuritySignalsReportMysqlRepository`, `SecuritySignalsWriterMysqlRepository` |
| `Criteria` | `SecuritySignalsAdminQueryRequestDTO`, `SecuritySignalsCursorDTO`, `SecuritySignalsQueryDTO` |
| `DTO` | `SecuritySignalRecordDTO`, `SecuritySignalsAdminPageResultDTO`, `SecuritySignalsSummaryDTO`, `SecuritySignalsViewDTO` |
| `Enum` | `SecuritySignalActorTypeEnum`, `SecuritySignalSeverityEnum` |
| `Exception` | `SecuritySignalsAdminQueryExecutionException`, `SecuritySignalsAdminQueryInvalidArgumentException`, `SecuritySignalsInvalidArgumentException`, `SecuritySignalsStorageException` |

#### BehaviorTrace

| Namespace | Public types |
|---|---|
| `Factory` | `BehaviorTraceFactory` |
| `Command` | `RecordBehaviorTraceCommand` |
| `Service` | `BehaviorTraceArchiver`, `BehaviorTraceDefaultPolicy`, `BehaviorTracePolicyInterface`, `BehaviorTraceReader`, `BehaviorTraceRecorder` |
| `Repository` | `BehaviorTraceAdminQueryInterface`, `BehaviorTraceQueryInterface`, `BehaviorTraceReportInterface`, `BehaviorTraceWriterInterface` |
| `Repository\Mysql` | `BehaviorTraceAdminQueryMysqlRepository`, `BehaviorTraceQueryMysqlRepository`, `BehaviorTraceReportMysqlRepository`, `BehaviorTraceWriterMysqlRepository` |
| `Criteria` | `BehaviorTraceAdminQueryRequestDTO`, `BehaviorTraceCursorDTO`, `BehaviorTraceQueryDTO` |
| `DTO` | `BehaviorTraceAdminPageResultDTO`, `BehaviorTraceRecordDTO`, `BehaviorTraceSummaryDTO`, `BehaviorTraceViewDTO` |
| `Enum` | `BehaviorTraceActorTypeEnum`, `BehaviorTraceActorTypeInterface` |
| `Exception` | `BehaviorTraceAdminQueryExecutionException`, `BehaviorTraceAdminQueryInvalidArgumentException`, `BehaviorTraceInvalidArgumentException`, `BehaviorTraceStorageException` |

#### DiagnosticsTelemetry

| Namespace | Public types |
|---|---|
| `Factory` | `DiagnosticsTelemetryFactory` |
| `Command` | `RecordDiagnosticsTelemetryCommand` |
| `Service` | `DiagnosticsTelemetryDefaultPolicy`, `DiagnosticsTelemetryPolicyInterface`, `DiagnosticsTelemetryReader`, `DiagnosticsTelemetryRecorder` |
| `Repository` | `DiagnosticsTelemetryAdminQueryInterface`, `DiagnosticsTelemetryQueryInterface`, `DiagnosticsTelemetryReportInterface`, `DiagnosticsTelemetryWriterInterface` |
| `Repository\Mysql` | `DiagnosticsTelemetryAdminQueryMysqlRepository`, `DiagnosticsTelemetryQueryMysqlRepository`, `DiagnosticsTelemetryReportMysqlRepository`, `DiagnosticsTelemetryWriterMysqlRepository` |
| `Criteria` | `DiagnosticsTelemetryAdminQueryRequestDTO`, `DiagnosticsTelemetryCursorDTO`, `DiagnosticsTelemetryQueryDTO` |
| `DTO` | `DiagnosticsTelemetryAdminPageResultDTO`, `DiagnosticsTelemetryEventKeyCountDTO`, `DiagnosticsTelemetryRecordDTO`, `DiagnosticsTelemetrySummaryDTO`, `DiagnosticsTelemetryViewDTO` |
| `Enum` | `DiagnosticsTelemetryActorTypeEnum`, `DiagnosticsTelemetryActorTypeInterface`, `DiagnosticsTelemetrySeverityEnum`, `DiagnosticsTelemetrySeverityInterface` |
| `Exception` | `DiagnosticsTelemetryAdminQueryExecutionException`, `DiagnosticsTelemetryAdminQueryInvalidArgumentException`, `DiagnosticsTelemetryInvalidArgumentException`, `DiagnosticsTelemetryStorageException` |

#### DeliveryOperations

| Namespace | Public types |
|---|---|
| `Factory` | `DeliveryOperationsFactory` |
| `Command` | `RecordDeliveryOperationCommand` |
| `Service` | `DeliveryOperationsDefaultPolicy`, `DeliveryOperationsPolicyInterface`, `DeliveryOperationsReader`, `DeliveryOperationsRecorder` |
| `Repository` | `DeliveryOperationsAdminQueryInterface`, `DeliveryOperationsQueryInterface`, `DeliveryOperationsReportInterface`, `DeliveryOperationsWriterInterface` |
| `Repository\Mysql` | `DeliveryOperationsAdminQueryMysqlRepository`, `DeliveryOperationsQueryMysqlRepository`, `DeliveryOperationsReportMysqlRepository`, `DeliveryOperationsWriterMysqlRepository` |
| `Criteria` | `DeliveryOperationsAdminQueryRequestDTO`, `DeliveryOperationsCursorDTO`, `DeliveryOperationsQueryDTO` |
| `DTO` | `DeliveryOperationRecordDTO`, `DeliveryOperationsAdminPageResultDTO`, `DeliveryOperationsChannelStatusCountDTO`, `DeliveryOperationsProviderStatusCountDTO`, `DeliveryOperationsSummaryDTO`, `DeliveryOperationsViewDTO` |
| `Enum` | `DeliveryActorTypeInterface`, `DeliveryChannelEnum`, `DeliveryOperationTypeEnum`, `DeliveryStatusEnum` |
| `Exception` | `DeliveryOperationsAdminQueryExecutionException`, `DeliveryOperationsAdminQueryInvalidArgumentException`, `DeliveryOperationsInvalidArgumentException`, `DeliveryOperationsStorageException` |

### URL and metadata sanitizers

The recorders call the sanitizers where section 6 says so. The host can also call them directly:

| Method | Result |
|---|---|
| `MetadataSanitizer::sanitize(array $metadata, array $sensitiveKeys = …)` | The array with `[redacted]` in place of every value whose key is sensitive, including keys of nested arrays. By default, these are the keys that the [five fail-open domains](#metadata-and-secrets) redact. The given array does not change. Throws `JsonException` when the arrays have more than 100 nested levels, as an array that contains itself always has, or more than 100,000 values. What is under a redacted key or in an object is not examined and does not count |
| `UrlSanitizer::sanitize(string $url, array $sensitiveKeys = …)` | The URL without its fragment. Credentials and the values of sensitive query keys, including nested keys, become `[redacted]`. A key also matches with `_` in place of every dot, space and `[`, because PHP can turn them into it. Parameters end at `&` and at the characters of PHP's `arg_separator.input`, and are joined with `&`. The other parameters stay in their order, repeated ones included, and the query is encoded again. The path is not changed. A URL that cannot be parsed becomes `[redacted]` |
| `UrlSanitizer::sanitizePath(string $url, array $sensitiveKeys = …)` | Only the path. The segment after a marker segment becomes `[redacted]` |

- Both URL methods look for `token`, `secret`, `password`, `key` and `signature` by default, and for the [names of one-time codes and session secrets](#names-of-one-time-codes-and-session-secrets) as a query key, a part of a nested one, or a whole path segment. They return `[redacted]` for a URL that PHP cannot parse.
- A list in `$sensitiveKeys` replaces all these defaults, and null, its default value, uses them. An empty list redacts no key.
- All matching ignores letter case. `sanitize()` finds a listed part anywhere in a key, so `monkey` contains `key`. `sanitizePath()` finds a listed marker only as a whole word between `-`, `_`, `.` and the ends of a segment: `/reset-token/abc` becomes `/reset-token/[redacted]`, but `/tokens/abc` stays as it is.
- Only the one segment after a marker is redacted. A secret elsewhere in a path, under another key or in free text is not recognized.

### Internal classes

A type marked `@internal` is not public API, and its signature can change in any release. This covers every class in `{Domain}\Builder` and `{Domain}\Mapper`, `Exception\RowHydrationException`, `AuthoritativeAuditOutboxQueueInterface`, `AuditTrailArchiveInterface` and `BehaviorTraceArchiveInterface` with their MySQL classes, and everything in `Common` that the table of [package-wide classes](#package-wide-classes) does not list. Because these three interfaces are internal, so are the constructors of `AuthoritativeAuditOutboxWorker`, `AuditTrailArchiver` and `BehaviorTraceArchiver`.

The other MySQL classes in `Repository\Mysql` are public so that the host can construct them in its composition root. Application code should depend on the interfaces in `Repository`.

## 4. Logging domains

| Domain | Records | When recording fails | Tables |
|---|---|---|---|
| AuthoritativeAudit | Security and governance changes, such as role assignments | Throws | `maa_event_logging_authoritative_audit_outbox`, `maa_event_logging_authoritative_audit_pending`, `maa_event_logging_authoritative_audit_log` |
| AuditTrail | Who viewed, searched or exported which data | Reports and returns | `maa_event_logging_audit_trail`, and optionally `maa_event_logging_audit_trail_archive` |
| SecuritySignals | Suspicious or denied activity, such as failed logins | Reports and returns | `maa_event_logging_security_signals` |
| BehaviorTrace | Operational changes: create, update and delete | Reports and returns | `maa_event_logging_behavior_trace`, and optionally `maa_event_logging_behavior_trace_archive` |
| DiagnosticsTelemetry | Technical conditions, such as errors and slow operations | Reports and returns | `maa_event_logging_diagnostics_telemetry` |
| DeliveryOperations | The states of asynchronous work: notifications, jobs and webhooks | Reports and returns | `maa_event_logging_delivery_operations` |

The host chooses the domain. No class routes an event by a domain name, and no domain writes to another domain's tables.

## 5. Construction

| Entry point | Result |
|---|---|
| `EventLoggingProviderFactory::createDefault(PDO $pdo, ClockInterface $clock, ?LoggerInterface $psrLogger = null)` | A provider with MySQL storage and default policies |
| `{Domain}Factory::create(PDO $pdo, ClockInterface $clock, ?LoggerInterface $psrLogger = null, ?{Domain}PolicyInterface $policy = null)` | One recorder. `AuthoritativeAuditFactory::create()` has no logger parameter |
| `EventLoggingProviderFactory::createReader(PDO $pdo)` | A provider of the six [readers](#readers) with MySQL storage |
| `{Domain}Factory::createReader(PDO $pdo)` | One reader. `AuditTrailFactory` and `BehaviorTraceFactory` also have the parameter `bool $includeArchive = false`, which adds the [archived events](#archiving-and-retention) |
| `AuditTrailFactory::createArchiver(PDO $pdo, ClockInterface $clock)`, `BehaviorTraceFactory::createArchiver(PDO $pdo, ClockInterface $clock)` | The [archiver](#archiving-and-retention) of the domain |
| `AuthoritativeAuditFactory::createOutboxWorker(PDO $pdo, ClockInterface $clock, ?PDO $logPdo = null, int $maxAttempts = 10)` | The [outbox worker](#outbox-worker) |
| `EventLoggingBindings::definitions()` | One closure per service, for a dependency injection container |
| The constructor of the domain's MySQL writer in `Repository\Mysql`, with `PDO $pdo` as its only parameter | The writer alone, for a host that creates the recorder itself |
| The recorder constructor | One recorder with a storage implementation chosen by the host |

The accessors of both providers are `authoritativeAudit()`, `auditTrail()`, `securitySignals()`, `behaviorTrace()`, `diagnosticsTelemetry()` and `deliveryOperations()`.

`EventLoggingBindings::definitions()` covers both providers, the six recorders, the six readers, the outbox worker with its default settings, the archivers of AuditTrail and BehaviorTrace, and the cursor query, Admin Query and [report](#reports) interfaces of the six domains. All of them use the one `PDO` of the container. The readers use the interface entries of the container, and the reading provider uses its reader entries, so an entry that the host replaces takes effect in both. The readers do not include archived events. A host that wants them replaces the entry of the reader with that of the domain's factory, such as `AuditTrailFactory::createReader($pdo, includeArchive: true)`. The container must provide `PDO` and `Maatify\SharedCommon\Contracts\ClockInterface`. It may lack `Psr\Log\LoggerInterface` when its `has()` method reports that; a container without `has()` is always asked for the logger. Exceptions of the container reach the host unchanged. A closure that receives anything without a `get()` method throws `LogicException`.

### Readers

A host reads the events of a domain through its `{Domain}Reader`:

| Method | Use |
|---|---|
| `paginate({Domain}AdminQueryRequestDTO $request)` | The normal way to read: numbered pages with filters and totals. See [Admin Query](#9-admin-query) |
| `find({Domain}QueryDTO $query)` | Large amounts of events, newest first. See [cursor reads](#8-cursor-reads) |
| `read(?{Domain}CursorDTO $cursor = null, int $limit = 100)` | Large amounts of events, oldest first. See [cursor reads](#8-cursor-reads) |
| `summarize()` and `trend()` | Counts for dashboards. See [reports](#reports) |

A reader implements `{Domain}AdminQueryInterface`, `{Domain}QueryInterface` and `{Domain}ReportInterface`. Its constructor takes one implementation of each, in this order, and it passes every call to them. Results and exceptions are therefore those of the interfaces. Only the default of `$cursor` is an addition.

Recording and reading are separate, so `EventLoggingProvider` gives no access to stored events, and a reader can use another connection, such as one to a read replica.

## 6. Recording

Every recorder has two methods with the same behavior: `record()` takes separate arguments, and `recordCommand()` takes the domain's command object. The recorder assigns the event ID and takes the event time from the clock.

### Argument order

`record()` and the command constructor of a domain take the same arguments in the same order. Every domain follows one order and leaves out what it does not have:

1. what happened: `action`, `eventKey` or `signalType`, then `severity` or `riskLevel`. In DeliveryOperations: `channel`, `operationType`, `status`, `attemptNo`;
2. the actor: `actorType`, `actorId`;
3. the entity or target: its type, then its ID. In AuditTrail, `subjectType` and `subjectId` follow;
4. `metadata`, or `payload` in AuthoritativeAudit;
5. the request: `correlationId`, `requestId`, `routeName`, `ipAddress`, `userAgent`;
6. the other fields of the domain: the referrer in AuditTrail, `durationMs` in DiagnosticsTelemetry, and the dates, provider and error in DeliveryOperations.

### Request context

`withRequestContext(RequestContext $context)` of the provider and of the five fail-open recorders returns a copy that adds request data to its events. The original does not change. All values of a `RequestContext` are optional:

| Values | Domains that store them |
|---|---|
| `correlationId`, `requestId` | All five |
| `routeName`, `ipAddress`, `userAgent` | AuditTrail, SecuritySignals, BehaviorTrace, DiagnosticsTelemetry |
| `referrerRouteName`, `referrerPath`, `referrerHost` | AuditTrail |

- `record()` and `recordCommand()` use a value of the context when the event has null for it. Every other value of the event wins, also an empty text.
- The values are cut, repaired and sanitized like those of an event, and the identifiers appear in failure reports in the same way.
- A copy keeps the storage, clock, policy, logger and class of the recorder. A new context replaces an earlier one as a whole.
- AuthoritativeAudit does not use a context. `withRequestContext()` of the provider keeps its recorder unchanged, and `correlationId` stays a required argument.

### Input rules

A command constructor throws `{Domain}InvalidArgumentException` when:

- an actor, entity, subject or target ID is not [valid](#host-identifiers);
- a required text is blank: the action, target type and correlation ID in AuthoritativeAudit; the event key and entity type in AuditTrail; the signal type in SecuritySignals; the action in BehaviorTrace; the event key in DiagnosticsTelemetry; the channel, operation type and status in DeliveryOperations;
- a DeliveryOperations attempt number is negative.

In the five fail-open domains `record()` catches this exception. Code that constructs a command itself receives it.

### Host identifiers

The IDs of actors, entities, subjects and targets come from the host. They have no foreign keys, and these rules apply in all six domains:

- An ID is an integer from 1, or text of 1 to 64 visible ASCII characters without spaces, such as a UUID or a ULID. Another value is rejected. An ID is never cut.
- An integer is stored as its decimal text, so `123` and `"123"` are the same ID. Text is not read as a number, so `"0123"` is another ID.
- An ID that the package returns, serializes or passes to a custom writer is always text or null.
- IDs are compared exactly, including letter case. The host must always write an ID in the same form.

The row ID and the cursor belong to the package and are integers.

### Text limits

Text is cut to its column size, counted in characters:

| Text | Characters |
|---|---|
| Actor type | 32 |
| Correlation ID | 36 |
| Request ID | 64 |
| Route name | 255 |
| IP address | 45 |
| User agent | 512 |
| Entity, subject and target type | 64 |
| AuthoritativeAudit and BehaviorTrace action | 128 |
| AuditTrail and DiagnosticsTelemetry event key | 255 |
| AuditTrail referrer route name and host | 255 |
| AuditTrail referrer path | 1024 |
| SecuritySignals signal type | 100 |
| SecuritySignals and DiagnosticsTelemetry severity | 16 |
| DeliveryOperations channel, status | 32 |
| DeliveryOperations operation type, provider, error code | 64 |
| DeliveryOperations provider message ID | 128 |
| DeliveryOperations error message | 16,383 |

- The five fail-open recorders replace invalid UTF-8 with `?`.
- AuthoritativeAudit does not repair text. MySQL in strict SQL mode rejects invalid UTF-8 that remains after the cut, and the storage exception reaches the caller. It rejects a blank or longer actor type instead of cutting it.
- The BehaviorTrace and DiagnosticsTelemetry recorders store the actor type and severity exactly as the policy returns them. The default policies fit them to their columns, and a custom policy must do the same.

### Actor types, severities and risk levels

Under the default policies:

| Value | Domains | Unlisted value |
|---|---|---|
| Actor type | AuditTrail, SecuritySignals | Kept and uppercased. A blank value becomes `ANONYMOUS` |
| Actor type | BehaviorTrace, DiagnosticsTelemetry | Kept. It is uppercased, and characters other than `A-Z`, `0-9`, `_`, `.`, `:` and `-` become `_`. An empty value becomes `ANONYMOUS` |
| Actor type | AuthoritativeAudit, DeliveryOperations | Kept and uppercased. An empty DeliveryOperations actor type is recorded as null |
| Severity | SecuritySignals | Kept and uppercased. A blank value becomes `INFO` and is reported to the fallback logger |
| Severity | DiagnosticsTelemetry | Kept. Text is uppercased; the value of a severity object keeps its letter case |
| Risk level | AuthoritativeAudit | Rejected. Only `LOW`, `MEDIUM`, `HIGH` and `CRITICAL` are supported, in any letter case |

DeliveryOperations stores the channel, operation type and status as given. Its enums list common values and do not restrict text.

A DiagnosticsTelemetry duration that is negative or above 4,294,967,295 milliseconds is recorded as null and reported to the fallback logger. A DeliveryOperations attempt number above 4,294,967,295, or a date that MySQL does not accept, such as one whose UTC year is below 0 or above 9999, has no safe replacement, so the event is not stored.

### Metadata and secrets

The host must not pass secrets. The package recognizes them only by array key, including the keys of nested arrays. It does not inspect other values, free text or objects, although JSON encoding can include the properties of an object.

- **The five fail-open domains** replace a value with `[redacted]` when its key contains `password`, `token`, `secret`, `key`, `authorization` or `cookie`, in any letter case, or names a one-time code or a session secret.
- **AuthoritativeAudit** stores the payload as given. Its default policy rejects a payload when a key contains `password`, `secret` or `token`, in any letter case, when a key names a one-time code or a session secret, or when the arrays have more than 100 nested levels, as an array that contains itself always has.

#### Names of one-time codes and session secrets

A key names such a secret when its last words are in this table. Words can be joined, or separated by any character that is not an ASCII letter or digit, or by letter case: `session_id`, `sessionId`, `SESSION-ID` and `sessionid` are the same. A number at the end is ignored.

| Secret | Last words of the key |
|---|---|
| One-time code | `otp`, `totp`, `hotp`, `pin`, `passcode`, `one time code`, `one time pass`, `one time pin` |
| One-time code | `code` after `otp`, `pin`, `verification`, `verify`, `confirmation`, `confirm`, `authentication`, `auth`, `authorization`, `login`, `sign in`, `access`, `security`, `recovery`, `backup`, `reset`, `activation`, `sms`, `mfa`, `2fa`, `tfa`, `two fa`, `two factor` or `step up` |
| Session | `session`, or `id`, `key` or `cookie` after `session`, `sess`, `phpsess` or `jsess` |
| Session | `sid`, `connect sid`, `cookie` or `set cookie`, only as the whole key |

- The plural counts too, except `sessions` and the names in the last row.
- Words after the secret make another name: `otp_attempts`, `session_count` and `sessions_ended` are kept.
- A boolean or null in metadata or in a payload is not a secret, so `require_otp => true` is kept.
- `code` alone, and any other name, is not recognized.
- A public reference to a session needs a name that is not in the table, such as `session_ref`.

#### Limits

The default policies accept up to 65,535 bytes of encoded metadata in AuditTrail and SecuritySignals, and 65,536 bytes in BehaviorTrace, DiagnosticsTelemetry and DeliveryOperations. Whatever the policy allows, metadata may have at most 100 nested levels, which is the limit of MySQL, and 100,000 values in its arrays. What is under a redacted key does not count. Values that objects encode to count toward the nested levels and the encoded size, but not toward the 100,000 values. The package cannot protect the process from metadata whose JSON does not fit in memory. Metadata that exceeds a limit, contains itself, or cannot be encoded, for example because an object in it throws, is replaced as a whole with an object that has an `error` key. The event is still recorded, and the fallback logger receives a warning. Missing or empty metadata is returned as an empty array. When a custom policy accepts metadata with a key longer than 65,535 bytes, MySQL rejects it and the event is not stored.

AuthoritativeAudit has no size limit of its own, but a payload with a key longer than 65,535 bytes fails as a storage failure. `max_allowed_packet` of the server also limits a payload, both as JSON text and in the form in which MySQL stores it. The stored form, which `JSON_STORAGE_SIZE()` measures, can be several times larger than the text when the payload has many small values. Recording a larger payload fails. MySQL returns JSON with added spaces, so a payload just below the limit can be stored and still be too large to read. MySQL then cuts it without an error, and `changes` is null although the payload is stored, until the limit is raised. Keep payloads well below the limit. The time and memory that a payload needs grow with its complete JSON, in which an array that is used several times appears each time.

MySQL sorts the events of the other five domains together with their metadata. A custom policy that accepts more metadata than the default must therefore keep each event below `sort_buffer_size` of the server, 256 KB by default. Otherwise reading that domain can fail with a storage exception, also for other events. The stored form counts here too, not the length of the JSON text that the policy receives.

AuditTrail passes `referrerPath` through `UrlSanitizer::sanitizePath()` with the default markers.

## 7. Failure behavior

**AuthoritativeAudit fails closed.** Every failure reaches the caller, and there is no fallback logger. An exception from a custom policy, writer or clock arrives unchanged.

The host must record inside the transaction of the audited change, on the same connection, and roll back when recording throws. The event is then stored only if the change is. Recording and reading never start, commit or roll back a transaction. Only the [outbox worker](#outbox-worker) and the [archivers](#archiving-and-retention) run their own.

**The other five domains fail open.** `record()` and `recordCommand()` never throw, except as described below for arguments of the wrong type. When an event cannot be stored, they return normally and report the failure to the fallback logger as an error. Without a logger, the event is lost silently. A failure of the logger itself is ignored. PHP can still run a destructor of a host object, such as a custom exception, after the recorder has finished. What that destructor throws is outside this rule.

PHP checks the types of the arguments before a recorder runs. An argument that does not have the declared type, such as an array for an ID, therefore throws PHP's `TypeError` in every domain, and nothing is reported.

A report describes a failure by these context keys:

| Key | Value |
|---|---|
| `exception_class` | The class of the exception that the recorder caught |
| `exception_code` | Its code, when it is an integer |
| `sqlstate` | The SQLSTATE of the `PDOException` behind it, when there is one |
| `driver_code` | The MySQL error number of the same `PDOException`, when it has one |

These other keys can appear:

| Key | Domain | Value |
|---|---|---|
| `reason` | All five | Why `record()` rejected the event, such as `Audit trail event key must not be empty.` It is a fixed text of the package that names the argument and never its value |
| `request_id`, `correlation_id` | All five | The identifiers of the event as they are stored, also when they come from the [request context](#request-context). Missing when there are none |
| `event_key` | AuditTrail, DiagnosticsTelemetry | The event key |
| `signal_type` | SecuritySignals | The signal type |
| `action` | BehaviorTrace | The action |
| `size` | All five | Size in bytes of metadata that exceeded the limit |
| `severity`, `recorded_severity` | SecuritySignals | The severity that the policy replaced, and the one that was recorded |
| `duration_ms` | DiagnosticsTelemetry | The duration that is out of range |

DeliveryOperations reports carry no name of the event, only its identifiers. In AuditTrail, an error names it only when the writer failed. In BehaviorTrace and DiagnosticsTelemetry, an error names it only when the writer failed, or `value()` of an actor type or severity from a custom policy. In every domain, an event that `record()` rejects as invalid has no name in its report, only the `reason`. The host must not put secrets in these fields. Apart from the `reason`, a report never contains the message of an exception. It never contains the trace or the exception itself, because these can include values of the event.

This limit applies only to reports. An exception that reaches the host, from AuthoritativeAudit, a writer, a read method or an archiver, can contain the text of the database or of the host's own code, such as an object in a payload that throws. The host must not show it to users or copy it into a log that must not contain event data.

Fail-open behavior belongs to the recorder. The writers, all read methods and the archivers throw.

### Writers

A writer is an implementation of the domain's storage interface: `AuthoritativeAuditOutboxWriterInterface`, or `{Domain}WriterInterface` in the other five domains. Its only method, `write()`, stores one DTO that the recorder has already prepared.

- The MySQL writers do not create event IDs, cut or repair text, apply the policy, redact secrets or limit metadata. A host that calls a writer directly must do this itself.
- They convert dates to UTC. In the five fail-open domains, `metadata` of the DTO is the JSON text that the recorder redacted and checked, and it is stored unchanged. The outbox writer encodes the payload itself, and also adds the event to the pending table.
- They throw `{Domain}StorageException` when the database fails, which includes text that is not valid JSON, or when the payload cannot be encoded. This includes the writers of the fail-open domains: only the recorder catches the exception and reports it.

## 8. Cursor reads

`{Domain}QueryInterface::find({Domain}QueryDTO $query)` returns an array of events, newest first (`occurred_at DESC, id DESC`). It suits exports, migrations and other sequential work with many events. For anything else, [Admin Query](#9-admin-query) is easier to use.

| Domain | Filters | Item |
|---|---|---|
| AuthoritativeAudit | actor, target, `action`, `correlationId` | `AuthoritativeAuditViewDTO` |
| AuditTrail | actor, `eventKey`, entity, subject, `requestId`, `correlationId` | `AuditTrailViewDTO` |
| SecuritySignals | actor, `signalType`, `severity`, `requestId`, `correlationId` | `SecuritySignalsViewDTO` |
| BehaviorTrace | actor, `action`, entity, `requestId`, `correlationId` | `BehaviorTraceViewDTO` |
| DiagnosticsTelemetry | actor, `eventKey`, `severity`, `requestId`, `correlationId` | `DiagnosticsTelemetryViewDTO` |
| DeliveryOperations | actor, target, `channel`, `operationType`, `status`, `requestId`, `correlationId` | `DeliveryOperationsViewDTO` |

- Actor, entity, subject and target each have a type filter and an ID filter, such as `actorType` and `actorId`. The ID filter accepts an integer or text. An ID that is not [valid](#host-identifiers) throws `{Domain}InvalidArgumentException`.
- Every query also accepts `after` and `before`, which are inclusive. Filters compare the whole value and are combined with AND.
- A date or cursor time whose UTC year is below 0 or above 9999 throws `{Domain}InvalidArgumentException`, because MySQL cannot compare it.
- Other text is compared with the collation of the shipped tables, `utf8mb4_unicode_ci`. It ignores letter case, accents and spaces at the end, so `admin` finds `ADMIN`. It also treats some other different characters as equal, such as two emoji, or a full-width and an ordinary letter, and it ignores some invisible characters. A result can therefore contain a value that differs from the filter.
- To continue with older events, pass the time and ID of the last event as `cursorOccurredAt` and `cursorId`. A query with only one of them throws `{Domain}InvalidArgumentException`.
- The default `limit` is 50. A limit below 1 becomes 1, and there is no upper limit.

`{Domain}QueryInterface::read(?{Domain}CursorDTO $cursor, int $limit = 100)` returns events oldest first (`occurred_at ASC, id ASC`), starting after the cursor or at the oldest event. The query runs while the result is iterated, so a failure can also appear there.

### Consistency of cursor reads

The order is deterministic. Over events that do not change, following the cursor returns each matching event once.

A cursor is a position in time, not a record of what was read. The event time comes from the host's clock before the event is stored, so events do not become visible in time order: a transaction can commit late, and the clocks of two servers can differ. Therefore, while events are being written:

- a traversal can miss an event that appears at a position it has already passed, and can include one that appears ahead of it;
- `read()` with a saved cursor never returns an event that appears later with a time at or before that cursor, unless it has the same time and a higher ID.

Cursor reads are therefore not exactly-once processing or complete incremental delivery. For one consistent traversal, the host can run all its reads in one `REPEATABLE READ` transaction. Between runs, the host owns the checkpoint, the overlap with the previous run and the detection of repeated events by event ID.

## 9. Admin Query

`{Domain}AdminQueryInterface::paginate({Domain}AdminQueryRequestDTO $request)` returns one page of events with totals. It is the normal way to read, such as for administrative screens.

### Request

| Domain | Filters |
|---|---|
| AuthoritativeAudit | `eventId`, `actorType`, `actorId`, `targetType`, `targetId`, `action`, `correlationId`, `after`, `before` |
| AuditTrail | `actorType`, `actorId`, `eventKey`, `entityType`, `entityId`, `subjectType`, `subjectId`, `requestId`, `correlationId`, `after`, `before` |
| SecuritySignals | `actorType`, `actorId`, `signalType`, `severity`, `requestId`, `correlationId`, `after`, `before` |
| BehaviorTrace | `actorType`, `actorId`, `action`, `entityType`, `entityId`, `requestId`, `correlationId`, `after`, `before` |
| DiagnosticsTelemetry | `actorType`, `actorId`, `eventKey`, `severity`, `requestId`, `correlationId`, `after`, `before` |
| DeliveryOperations | `id`, `eventId`, `channel`, `operationType`, `actorType`, `actorId`, `targetType`, `targetId`, `status`, `correlationId`, `requestId`, `provider`, `providerMessageId`, `errorCode`, `after`, `before`, and the filters below |

The constructor of the request throws `{Domain}AdminQueryInvalidArgumentException` for invalid filters:

- Text is compared as in [cursor reads](#8-cursor-reads), except in the DeliveryOperations filters `errorMessageLike` and `metadataFilters`.
- Text is trimmed, and blank text means no filter. Text that is longer than its column or not valid UTF-8 is rejected.
- An ID that is not [valid](#host-identifiers), a reversed range and a date whose UTC year is below 0 or above 9999 are rejected. `after` and `before` are inclusive and may be equal.
- In AuditTrail and BehaviorTrace, an ID filter requires its type filter. In the other domains the two are independent.

DeliveryOperations has these additional filters:

| Filter | Meaning |
|---|---|
| `attemptNoMin`, `attemptNoMax` | Inclusive range of attempt numbers. A negative number and a reversed range are rejected |
| `scheduledAfter`, `scheduledBefore`, `completedAfter`, `completedBefore` | Inclusive date ranges. A reversed range is rejected |
| `errorMessageLike` | Text of up to 128 characters that the error message contains. `%` and `_` have no special meaning. Characters are compared one by one: letter case, full-width forms and an accent that is part of its character, such as `é`, are ignored. Two emoji differ, `ß` does not match `ss`, and invisible characters and separate marks count, such as Arabic diacritics |
| `metadataFilters` | Array of up to five entries, from JSON path to the value to match |
| `nullStateFilters` | Array from field name to `true`, which requires SQL `NULL`, or `false`, which requires a stored value. Another field or a value that is not a boolean is rejected. Fields: `actorType`, `actorId`, `targetType`, `targetId`, `scheduledAt`, `completedAt`, `correlationId`, `requestId`, `provider`, `providerMessageId`, `errorCode`, `errorMessage` |

Rules for `metadataFilters`:

- A path is `$` followed by one to five keys, each written as `.` and then letters `A-Z` or `a-z`, digits or `_`, such as `$.order.id`. It has at most 64 bytes. Every part is an object key, so array positions, wildcards and keys such as `a-b` are not supported.
- The value is a string, integer, float, boolean or null that can be encoded as JSON. Arrays, objects, invalid UTF-8, `INF` and `NAN` are rejected.
- The path must exist, and its value must contain the filter value in the sense of MySQL's `JSON_CONTAINS()`. A scalar matches an equal scalar, or an array that has it as an element. The text `'1'` does not match the number `1`, but `1.0` does. Text matches only the same characters, including letter case, accents and spaces, and not a part of a longer string.
- The value null matches a JSON `null` that is stored at the path. It does not match a missing path or an event without metadata. SQL `NULL` in a column is a different state, which only `nullStateFilters` tests.

Some of these columns have no index. The host decides who may run such a query on a large table.

### Page and order

| Field | Rule |
|---|---|
| `page` | A missing, invalid or lower value becomes 1. A page after the last one returns the first |
| `perPage` | A missing or invalid value becomes 20. Other values are limited to 1 to 200 |
| `sortBy` | Only `occurred_at` is supported. Another key is replaced by it |
| `sortDirection` | `ASC` or `DESC`. Another value becomes `DESC` |

`sortBy` and `sortDirection` fall back separately, so an unsupported key with `ASC` returns the oldest events first. A sort key of more than 64 characters, a direction of more than 4, and invalid UTF-8 are rejected. Events with the same time are ordered by `id DESC`.

### Result

`{Domain}AdminPageResultDTO` has these fields, in this order: `items`, `page`, `perPage`, `total`, `filtered`, `totalPages`, `hasNext`, `hasPrevious`, `sortBy`, `sortDirection`. Its items have the same type as in cursor reads. `total` counts all events that the reader reads, which is the whole table, or both tables with the [archive](#archiving-and-retention). `filtered` counts the matching events. Without matches, `page` is 1 and `totalPages` is 0. The result can be iterated, which yields its items.

The counts and the events are separate reads, so concurrent writes can make them disagree. When they must agree, the host must call `paginate()` in a transaction whose isolation level gives all reads one snapshot, such as `REPEATABLE READ`. An open transaction alone does not guarantee that.

### Reports

`{Domain}ReportInterface` counts events for dashboards, as [EL-DEC-019](docs/decisions/EL-DEC-019-REPORTS.md) decided.

| Method | Result |
|---|---|
| `summarize({Domain}AdminQueryRequestDTO $request, int $top = 10)` | `{Domain}SummaryDTO`: totals and the most frequent values |
| `trend({Domain}AdminQueryRequestDTO $request, TrendIntervalEnum $interval, DateTimeZone $timeZone)` | A list of `TrendPointDTO`, one for each period, oldest first |

- Both use the filters of the [request](#request), which decide the same events as for a page. `after` and `before` are required here. `page`, `perPage`, `sortBy` and `sortDirection` have no effect.
- `$top` is the longest length of each list, from 1 to 100.
- A missing date, an invalid `$top` or a trend of more than 1000 periods throws `{Domain}AdminQueryInvalidArgumentException` before any query.
- Reports only read, and they use no transaction of their own. The totals and lists of a summary are separate reads, so the rule for [counts that must agree](#result) applies.
- In AuthoritativeAudit, a report counts an event only after the [outbox worker](#outbox-worker) has copied it, like [every other read](#10-stored-events).
- A report reads every matching event. The host decides which ranges it offers on a large table.

**Summary.** A `{Domain}SummaryDTO` starts with two totals:

| Field | Meaning |
|---|---|
| `events` | Number of matching events, equal to `filtered` of a page |
| `actors` | Number of different actors, by type and ID. The events of one actor type without an ID count as one actor. A DeliveryOperations event without an actor type and ID has no actor |

The lists of the most frequent values follow, in this order:

| Domain | Lists |
|---|---|
| AuthoritativeAudit | `topActions`, `topRiskLevels`, `topActors`, `topTargetTypes` |
| AuditTrail | `topEventKeys`, `topActors`, `topEntityTypes` |
| SecuritySignals | `topSignalTypes`, `topSeverities`, `topActors`, `topIpAddresses` |
| BehaviorTrace | `topActions`, `topActors`, `topEntityTypes` |
| DiagnosticsTelemetry | `topEventKeys`, `topSeverities`, `topRouteNames` |
| DeliveryOperations | `topStatuses`, `topChannelStatuses`, `topProviderStatuses`, `topErrorCodes` |

`topActors` is a list of `ActorCountDTO` with `actorType`, `actorId` and `events`. `actorId` is null for events without an ID. The other lists, except the three below, contain `ValueCountDTO` with `value` and `events`. `value` is null for SecuritySignals events without an IP address, for BehaviorTrace events without an entity type, for DiagnosticsTelemetry events without a route name and for DeliveryOperations events without an error code.

In DiagnosticsTelemetry, `topEventKeys` contains `DiagnosticsTelemetryEventKeyCountDTO`, which has two more fields after `value` and `events`:

| Field | Meaning |
|---|---|
| `averageDurationMs` | Average `durationMs` of the matching events with this key, rounded to whole milliseconds |
| `longestDurationMs` | Longest `durationMs` of these events |

Events without a duration count in `events` but not in the average. Both fields are null when no event of the key has a duration.

In DeliveryOperations, two lists count each combination of two fields:

| List | Entries |
|---|---|
| `topChannelStatuses` | `DeliveryOperationsChannelStatusCountDTO` with `channel`, `status` and `events` |
| `topProviderStatuses` | `DeliveryOperationsProviderStatusCountDTO` with `provider`, `status` and `events`. `provider` is null for events without a provider |

DeliveryOperations reports count events and not messages. A message that was queued, sent and delivered can have three events.

A list starts with the highest count, and equal counts are ordered by value, null first. Values that the [collation of the tables](#8-cursor-reads) treats as equal, such as `View` and `view`, are counted together under one of their spellings. IDs are compared exactly.

**Trend.** A `TrendPointDTO` has `start`, a date in the given time zone, and `events`. Each period ends where the next one starts.

- The periods are those of the clock and calendar of the time zone: `HOUR`, `DAY`, `WEEK` from Monday, and `MONTH`. A day on which the clock changes is shorter or longer than 24 hours, usually 23 or 25, and it starts later than 00:00 when the clock skips midnight. An hour that happens twice gives two periods.
- Rarely, a clock changes in the middle of an hour, or goes back to midnight or to the day before. An event close to such a change can be counted in the period before or after, but no event is lost or counted twice.
- The first period contains `after` and the last one contains `before`. The `start` of the first one can be earlier than `after`, but only events inside the range are counted. A period without events has 0.
- MySQL has no 29 February in the year 0. A trend counts events from January and February of that year one day too late.

## 10. Stored events

**AuthoritativeAudit reads only `maa_event_logging_authoritative_audit_log`.** The recorder writes to the outbox, which is the authoritative record. `find()`, `read()` and `paginate()` return an event only after the [outbox worker](#outbox-worker) has copied it, and `summarize()` and `trend()` do not count it before that. The payload is then in `changes`, and `ipAddress` and `userAgent` are null, because the outbox does not have them.

Dates are stored, filtered and compared in UTC, whatever timezone they carry.

Reading a row follows these rules:

- A missing required value, a host identifier that is neither text nor an integer, a number that does not fit a PHP `int`, or a date that does not exist raises the domain's storage exception. The value is never replaced.
- JSON objects and lists become arrays. Scalar or corrupt JSON becomes null, and so does SQL `NULL` in the DiagnosticsTelemetry `metadata` column. The package never writes such a `NULL`.
- Text, including the actor type and the severity, is returned exactly as it is stored. A policy applies only to recording, so reading never calls it.

### Outbox worker

`AuthoritativeAuditOutboxWorker` copies AuthoritativeAudit events from the outbox to the log. The host runs it, such as from cron.

| Method | Result |
|---|---|
| `run(int $limit = 500)` | Copies up to `$limit` events that are due. A lower limit than 1 becomes 1. Returns an `AuthoritativeAuditOutboxRunResultDTO` with `copied`, `failed` and `status` |
| `status()` | An `AuthoritativeAuditOutboxStatusDTO`: `pending`, the events that wait; `setAside`, the events that are no longer tried; `oldestPendingSeconds`, the age of the oldest event that waits, or null |
| `retrySetAside()` | Returns all events that were set aside to the queue with new attempts, and returns their number |

- Copying an event twice leaves one row in the log, and several workers can run at the same time. An event that another worker holds is skipped and counts neither as copied nor as failed.
- The worker never changes the outbox.
- An event that cannot be copied does not stop the others. It is tried again after 1 minute, and the wait doubles up to 60 minutes. When it has failed `$maxAttempts` times, it is set aside.
- The pending table keeps the class and codes of the last failure, or a fixed text of the package, and never the message of the database.
- `run()` throws `AuthoritativeAuditStorageException` when a database cannot be reached or the pending table cannot be used. This does not count as an attempt. Events that were already copied stay copied.
- Each event has its own transaction. Both connections must therefore be in autocommit mode without an open transaction. Otherwise `run()` and `retrySetAside()` throw before they change anything.
- With `$logPdo`, the log can be in another database. The outbox and the pending table are always on `$pdo`. An event that is larger than `max_allowed_packet` of the log's server allows then counts as a failed attempt, with the text `The event is larger than max_allowed_packet of the log allows.` The limit of the `$pdo` server applies too. An event that this server cannot return whole also counts as a failed attempt, with the codes `22032 3140`.
- The database account of the worker needs `SELECT` on the outbox, `SELECT`, `UPDATE` and `DELETE` on the pending table, and `SELECT`, `INSERT` and `UPDATE` on the log. The recorder needs only `INSERT` on the outbox and the pending table.
- One worker copies events in the order in which they were recorded, and those that wait for another attempt come after the others. Events that `retrySetAside()` returned take their original place again. Several workers together keep no order. An event that is copied late can lie behind the cursor of a [cursor read](#8-cursor-reads).

### Archiving and retention

An archiver moves old events of its domain to an archive table and deletes events that are no longer needed, as [EL-DEC-020](docs/decisions/EL-DEC-020-ARCHIVING-AND-RETENTION.md) decided. Only `AuditTrailArchiver` and `BehaviorTraceArchiver` exist so far, and they work in the same way. Nothing is moved or deleted until the host calls a method, such as once a day from cron.

| Domain | Original table | Archive table |
|---|---|---|
| AuditTrail | `maa_event_logging_audit_trail` | `maa_event_logging_audit_trail_archive` |
| BehaviorTrace | `maa_event_logging_behavior_trace` | `maa_event_logging_behavior_trace_archive` |

| Method | Effect |
|---|---|
| `archive(int $olderThanDays, int $limit = 10000)` | Moves events from the original table to the archive table, unchanged and with their `id` |
| `deleteArchived(int $olderThanDays, int $limit = 10000)` | Permanently deletes events from the archive table |
| `deleteWithoutArchiving(int $olderThanDays, int $limit = 10000)` | Permanently deletes events from the original table. It does not need or use the archive table |

- The age of an event is counted from `occurred_at` to the time of the host's clock, in days of 24 hours. `$olderThanDays` must be from 1 to 36500; another value throws `{Domain}InvalidArgumentException`. An event of exactly this age stays.
- A run handles up to `$limit` events, the oldest first. A lower limit than 1 becomes 1.
- Each method returns a `RetentionRunResultDTO`: `events`, the number of events moved or deleted, and `hasMore`, whether events older than this age are still there when the run ends. The cause can be the limit, or another run or transaction that holds an event.
- The archive table is optional. Create it from its own file, `schema/schema.{archive table}.sql`, in the database of the original table. When it is missing, or when the names, types, collations or nullability of its columns differ from the original table, `archive()` throws `{Domain}StorageException` and moves nothing. A host that changes one of the tables must therefore change both.
- Events are handled in batches of up to 1000, each with its own transaction, so a failure or a crash leaves every event in exactly one table. When a run fails, it throws, the batches before the failure stay done, and the next run continues. The connection must be in autocommit mode without an open transaction. Otherwise the methods throw before they change anything.
- Several runs can work at the same time. A recorder does not wait for a run.
- The database account needs `SELECT` and `DELETE` on both tables, and `INSERT` on the archive table.
- When the server writes a binary log, its `binlog_format` must be `ROW`, the default of MySQL, or `MIXED`. With `STATEMENT`, every run throws and changes nothing.
- Do not empty the original table with `TRUNCATE`. It restarts the IDs, and an event whose ID the archive already has cannot be moved.

A reader from `{Domain}Factory::createReader($pdo, includeArchive: true)` reads both tables as if they were one: `paginate()` and its totals, `find()`, `read()`, `summarize()` and `trend()`. The archive table must then exist. Without the option, a reader uses only the original table, and an event disappears from its results when it is moved. A late page takes longer with the archive, because MySQL first collects all events up to that page from both tables.

### DTOs

Every domain uses separate types for the event to store and the stored event. Only the stored event has an `id`.

An event has these kinds of fields:

- **Identity:** `event_id` identifies the event. The recorder assigns it, and it is unique in its table. An event in the AuthoritativeAudit log keeps the `event_id` that it has in the outbox. `id` is the key of the row in one table. An archived event keeps both.
- **Order:** `occurred_at` and then `id`. In the AuthoritativeAudit outbox, the time of the event is `created_at`.
- **Content:** all other fields.

No field is mutable, and an event has no lifecycle of its own. The package never updates an event. It moves or deletes one only when the host runs an [archiver](#archiving-and-retention). The rows of the pending table are not events. In DeliveryOperations, `status`, `attempt_no`, `scheduled_at` and `completed_at` describe the delivery at the time of the event, and a new state is a new event with its own `event_id`.

DTOs are immutable and implement `JsonSerializable`:

- Stored values are kept as they are.
- Dates become ISO 8601 with microseconds and offset (`Y-m-d\TH:i:s.uP`), so a cursor can be rebuilt from them.
- No labels, translations, HTML, links or other display fields are added.

## 11. Exceptions

| Exception | Raised when |
|---|---|
| `{Domain}InvalidArgumentException` | A command, a cursor query or the age given to an archiver is invalid. In AuthoritativeAudit also when the recorder rejects the payload, the risk level or the actor type, and when the outbox worker gets a maximum of attempts below 1 |
| `{Domain}StorageException` | The database fails, including during pagination, a stored row is invalid, or the outbox writer cannot encode the payload. Also when the outbox worker or an archiver gets a connection with an open transaction or without autocommit, when the archive table is missing, and when `archive()` finds different columns in it |
| `{Domain}AdminQueryInvalidArgumentException` | An Admin Query request is invalid, or a [report](#reports) gets an invalid argument or a request without its dates |
| `{Domain}AdminQueryExecutionException` | `maatify/php-persistence` rejects the pagination configuration or the query definition, before the database is involved |

All of them implement `EventLoggingExceptionInterface`. The storage and execution exceptions keep the original failure as `getPrevious()`: a `PDOException`, a `JsonException`, or an exception of the pagination library or the row mapper. When an object in an AuthoritativeAudit payload throws something other than a `JsonException`, that exception is the `getPrevious()` of the `JsonException`. The storage exception for a connection that the outbox worker cannot use has no `getPrevious()`.

Two calls throw an exception of PHP itself, which does not implement the interface: `MetadataSanitizer::sanitize()` throws `JsonException` for an array above its limits, which the recorders handle, and the definitions of `EventLoggingBindings` throw `LogicException` when the container has no `get()` method.

The package does not wrap what the host's own code throws, such as a policy, clock, writer or container. An object that throws while the outbox writer encodes the payload is the exception: it leads to `AuthoritativeAuditStorageException`. Where such a throwable reaches the caller, it arrives as the same object. It implements the interface only if the host chose such a type, so code that must handle every failure cannot rely on the interface alone.

Database failures become storage exceptions under every PDO error mode, including a fetch that fails part-way. Storage exceptions use the `MAATIFY_ERROR` code, because the cause is not always the connection. Their message includes the message of the original failure, so the [rule for exceptions that reach the host](#7-failure-behavior) applies.

## 12. Database schema

The package supports MySQL only, from version 8.0. It is tested on 8.0 and 8.4. MySQL 5.7 is not supported. It has one SQL file per domain in `schema/`, and one for each optional [archive table](#archiving-and-retention); the [schema index](schema/README.md) lists the files and tables. The host applies them with its own migration tool, because the package never changes the database structure. The connection must use the `utf8mb4` character set and strict SQL mode, `STRICT_TRANS_TABLES` or `STRICT_ALL_TABLES`. Strict mode is the default of MySQL 8.0 and 8.4. Without it, MySQL changes a value that does not fit its column and stores it without an error. Neither the fallback logger nor AuthoritativeAudit can notice that.

The columns of [host identifiers](#host-identifiers) are `VARCHAR(64)` with the collation `utf8mb4_bin`. All other text uses `utf8mb4_unicode_ci`.

## 13. Extension points

| Extension | Domains |
|---|---|
| `{Domain}PolicyInterface` | All six |
| `AuthoritativeAuditActorTypeInterface`, `BehaviorTraceActorTypeInterface`, `DiagnosticsTelemetryActorTypeInterface`, `DeliveryActorTypeInterface` | The matching domain |
| `DiagnosticsTelemetrySeverityInterface` | DiagnosticsTelemetry |
| The storage and query interfaces in `Repository`, except the internal queue and archive | All six |
| `AuthoritativeAuditReportInterface`, `AuditTrailReportInterface`, `SecuritySignalsReportInterface`, `BehaviorTraceReportInterface`, `DiagnosticsTelemetryReportInterface`, `DeliveryOperationsReportInterface` | The matching domain |
| Subclasses of `{Domain}DefaultPolicy` and `{Domain}Recorder` | All six |

Every other class is `final`. To replace storage or reading, implement the interface.

A custom writer must throw when it cannot store the event, in every domain. In a fail-open domain, a writer that hides its failure also hides it from the fallback logger. An AuthoritativeAudit writer must also write inside the caller's transaction. The outbox worker copies only events that are in the outbox and in the pending table.

## 14. Package boundaries

The package does not provide:

- a generic logger, recorder, repository or table, or anything that works across domains. The exceptions are only types: a [request context](#request-context) gives several domains the same request data, the [reports](#reports) share the types of their counts and periods, and the [archivers](#archiving-and-retention) share the type of their result;
- controllers, routes, permissions, user interfaces, exports, translated text or the names behind actor IDs;
- dashboards, free-text search or arbitrary filters;
- a scheduler that runs the outbox worker or an archiver, or a retention period. The host sets the period;
- archiving and retention in the domains other than AuditTrail and BehaviorTrace.

[Deferred scope](docs/architecture/DEFERRED_SCOPE.md) records which of these are still to come.

Under the engineering standards, Operational Read / Reporting is **In Scope**, because the package owns the stored events of its six domains. Its current read contracts are the [cursor reads](#8-cursor-reads), [Admin Query](#9-admin-query) and [reports](#reports) of each domain.

## 15. Package-specific decisions

- The six logging domains are the public boundary, so there is no Admin and Customer split.
- Every domain keeps its own exceptions instead of one shared hierarchy, because their failure behavior differs.
- Container definitions are optional plain closures.
- No SQL file lives under `src/`.

## 16. Supporting documentation

- [README](README.md): overview.
- [Usage Guide](docs/guides/USAGE_GUIDE.md) and [examples](examples/): how to use the package.
- [Schema index](schema/README.md): SQL files and tables.
- [Logging domain rules](docs/architecture/LOGGING_DOMAIN_RULES.md): how to classify an event.
- [Authoritative audit pipeline](docs/architecture/AUTHORITATIVE_AUDIT_PIPELINE.md): the outbox and the log.
- [Storage and schema](docs/architecture/STORAGE_AND_SCHEMA.md), [logging architecture](docs/architecture/LOGGING_ARCHITECTURE.md), [cursor read design](docs/architecture/PRIMITIVE_READ_QUERY_SUPPORT_DESIGN.md) and [Admin Query architecture](docs/architecture/ADMIN_QUERY_API_ARCHITECTURE.md): design background.
- [Admin Query roadmap](docs/roadmap/ADMIN_QUERY_API_ROADMAP.md): planned work.
- [Testing strategy](TESTING_STRATEGY.md): quality gates.
