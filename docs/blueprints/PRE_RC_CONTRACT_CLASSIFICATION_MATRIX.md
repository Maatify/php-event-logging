# Pre-RC Contract Classification Matrix

- **Status:** Proposed. The Owner has not decided the changes below, and none of them is implemented.
- **Role:** Companion of the [Consolidation Blueprint](PRE_RC_CONTRACT_SURFACE_CONSOLIDATION_BLUEPRINT.md): the deliverable of its Step 1, the result of its Steps 2 to 6, and the input for the Owner gate in Step 7
- **Reviewed state:** `main` at `babfbbb8d00aa1a9b2de00ec63d7631833b50afa`

This document classifies every public type of the package as `KEEP`, `REMOVE` or `REPLACE`. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#3-public-runtime-api-inventory) lists the types and owns their current contract. `{Domain}` stands for each of the six domains unless a row names some of them.

## Evidence

- **Origin.** "Legacy" means that a class of the same name is in `maatify/event-logging` `v1.0.0`, commit `9f15eab7840940898e420bffde9e491e8d800139`, which is part of this repository's history. "New" means that it was added later. The origin is evidence only: under [EL-DEC-001](../decisions/EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md) the legacy surface is not a compatibility target.
- **Use.** The search covered `src/`, `tests/`, `examples/` and the consumer documentation. Host repositories were not searched. The Owner states that nobody uses this package yet.
- **Tests.** Unit tests are under `tests/Unit/{Domain}/`, in a folder named after the namespace of the type. The tables name the other tests that protect a contract.

## Decisions for the Owner

| ID | Question | Recommendation |
|---|---|---|
| C1 | Should BehaviorTrace and DiagnosticsTelemetry separate the event to store from the stored event, and stop applying the policy when they read? | Yes, both parts |
| C2 | Should `read()` stay in these two domains? | Keep it as it is |
| C3 | Should all domains use one name for the interface that stores events? | Yes, `Writer` and `write()` |
| C4 | Should the factories keep a public method that builds only the writer? | Remove it |
| C5 | Should the remaining open MySQL classes and exceptions become `final`? | Yes |

### C1: Event DTOs with two roles

`BehaviorTraceEventDTO` and `DiagnosticsTelemetryEventDTO` are used both to store an event and to return it. The other four domains have separate types. This causes two problems:

- **An invented ID.** The recorder must set `id` to 0, because an event has no database ID before it is stored. The type therefore allows a value that no stored event has.
- **Reading can change stored values.** The row mapper passes the stored actor type, and in DiagnosticsTelemetry also the severity, through the write policy. With the default policies, a stored `partner` is returned as `PARTNER` and a stored `notice` as `NOTICE`. SecuritySignals returns the same values unchanged. A host with its own policy must also give it to every query class, and `EventLoggingBindings` cannot do that.

**Proposed replacement**, following the other four domains:

- `{Domain}RecordDTO` for the event to store, without an ID.
- `{Domain}ViewDTO` for the stored event, with the actor type and severity as the stored text.
- `{Domain}EventDTO` and `{Domain}ContextDTO` are removed. The fields of the context move into the two new types.
- The two policy interfaces return text, as the policies of the other domains do.
- The query repositories and row mappers of the two domains no longer take a policy.

The smaller alternative adds only the `RecordDTO` and keeps the `EventDTO` for reading. It removes the invented ID but not the second problem.

**Effect:** the JSON of a returned event loses the nested `context` object, and its fields move to the top level. The rules about a policy during reading change in the Package Reference, the [Admin Query architecture](../architecture/ADMIN_QUERY_API_ARCHITECTURE.md), the [cursor read design](../architecture/PRIMITIVE_READ_QUERY_SUPPORT_DESIGN.md) and the Usage Guide.

### C2: `read()` and its cursor DTOs

`read()` returns events from the oldest to the newest, starting after a cursor. `find()` returns only the newest first, so it cannot continue forward from a saved position. `read()` is therefore not a duplicate. Example 11 and the Usage Guide show it, and Unit, Regression and Integration tests cover it.

Only two domains have it, it accepts no filters, and its default limit is 100 instead of 50. No document gives a reason for these differences.

**Recommendation:** keep it unchanged. Removing it would lose a capability. Adding it to the other four domains later would add a method to a public interface, so it is a compatible change for callers but not for a host that implements the interface. If the Owner expects that need, it is cheaper to add it before the first release.

### C3: Names of the storage interfaces

| Domain | Interface | Method | Factory method |
|---|---|---|---|
| AuthoritativeAudit | `AuthoritativeAuditOutboxWriterInterface` | `write()` | `createWriter()` |
| BehaviorTrace | `BehaviorTraceWriterInterface` | `write()` | `createWriter()` |
| AuditTrail, SecuritySignals, DiagnosticsTelemetry | `{Domain}LoggerInterface` | `write()` | `createLogger()` |
| DeliveryOperations | `DeliveryOperationsLoggerInterface` | `log()` | `createLogger()` |

In the five fail-open domains these interfaces do the same work, so the differences carry no meaning. "Logger" is also easy to confuse with the PSR-3 logger that the same factories accept.

**Proposed replacement:** `{Domain}WriterInterface::write()` and `{Domain}WriterMysqlRepository` in all five fail-open domains. AuthoritativeAudit keeps `OutboxWriter`, because that name states a real difference: it writes to the outbox inside the caller's transaction.

### C4: Factory methods that build only the writer

`createWriter()` and `createLogger()` return a new MySQL writer. The class of that writer is public and its constructor takes the same single argument, as example 02 shows. Outside the factories themselves, no code, test or example calls these methods. The Package Reference is the only consumer document that mentions them.

**Recommendation:** remove them from the public API, so that there is one way to build a writer alone: its constructor.

### C5: Classes that can be extended by accident

Of the public classes, 33 are not `final`. Twelve of them are the default policies and recorders:

- The **six default policies** stay open. Extending one to change a single rule is useful, and the package's own tests do it.
- The **six recorders** stay open. They have no interface, so a closed class would leave a host no way to replace one in its tests.

The other 21 have no such reason, and similar classes are already `final`:

| Kind | Open | Already `final` |
|---|---|---|
| Writers | All six | None |
| Cursor query repositories | AuditTrail, BehaviorTrace, DiagnosticsTelemetry | AuthoritativeAudit, SecuritySignals, DeliveryOperations |
| Storage exceptions | All six | None |
| Both Admin Query exceptions | AuditTrail, SecuritySignals, BehaviorTrace | AuthoritativeAudit, DiagnosticsTelemetry, DeliveryOperations |

**Recommendation:** make these 21 classes `final`. After a stable release, closing a class breaks a contract, but opening one does not. The interfaces in `Repository` remain the way to replace storage.

## Matrix

### Recording

| Surface | Origin | Purpose and overlap | Protected by | Class |
|---|---|---|---|---|
| `{Domain}Recorder::record()` | Legacy | Takes separate arguments. In the fail-open domains it also catches invalid input, which `recordCommand()` cannot do because the command is constructed before the call | `RecorderInputHandlingTest`, `RecorderToMysqlTest` | KEEP |
| `{Domain}Recorder::recordCommand()` | Legacy | Takes a prepared command. `record()` delegates to it, so there is one implementation | Same | KEEP |
| `RecordAuthoritativeAuditCommand`, `RecordAuditTrailCommand`, `RecordSecuritySignalCommand`, `RecordBehaviorTraceCommand`, `RecordDiagnosticsTelemetryCommand`, `RecordDeliveryOperationCommand` | Legacy | Input of one event, validated on construction. The names use the singular because each records one event | Unit | KEEP |
| `AuthoritativeAuditOutboxWriteDTO`, `AuditTrailRecordDTO`, `SecuritySignalRecordDTO`, `DeliveryOperationRecordDTO` | Legacy | Prepared event that a writer stores | Unit, Integration | KEEP |
| `BehaviorTraceEventDTO`, `DiagnosticsTelemetryEventDTO`, `BehaviorTraceContextDTO`, `DiagnosticsTelemetryContextDTO` | Legacy | One type for storing and for reading | Unit, Integration | REPLACE, C1 |
| `AuthoritativeAuditOutboxWriterInterface` | Legacy | Transactional outbox. The name is a real difference | Integration | KEEP |
| `BehaviorTraceWriterInterface` | Legacy | Storage contract with the target name. Its parameter type changes with C1 | Unit, Integration | KEEP |
| `AuditTrailLoggerInterface`, `SecuritySignalsLoggerInterface`, `DiagnosticsTelemetryLoggerInterface`, `DeliveryOperationsLoggerInterface` | Legacy | The same role under another name | Unit, Integration | REPLACE, C3 |
| `AuditTrailLoggerMysqlRepository`, `SecuritySignalsLoggerMysqlRepository`, `DiagnosticsTelemetryLoggerMysqlRepository`, `DeliveryOperationsLoggerMysqlRepository` | Legacy | MySQL storage of these interfaces | Unit, Integration | REPLACE, C3 and C5 |
| `AuthoritativeAuditOutboxWriterMysqlRepository`, `BehaviorTraceWriterMysqlRepository` | Legacy | MySQL storage | Unit, Integration | REPLACE, C5 |

### Policies and value types

| Surface | Origin | Purpose and overlap | Protected by | Class |
|---|---|---|---|---|
| `AuthoritativeAuditPolicyInterface`, `AuditTrailPolicyInterface`, `SecuritySignalsPolicyInterface`, `DeliveryOperationsPolicyInterface` | Legacy | Extension point for recording rules. Its methods return text | Unit, `DomainFactoryTest` | KEEP |
| `BehaviorTracePolicyInterface`, `DiagnosticsTelemetryPolicyInterface` | Legacy | The same extension point, but it returns objects and also runs during reading | Unit, `ReadBoundaryTest` | REPLACE, C1 |
| `{Domain}DefaultPolicy` | Legacy | Default rules, open for extension | Unit | KEEP |
| `AuthoritativeAuditActorTypeInterface`, `BehaviorTraceActorTypeInterface`, `DiagnosticsTelemetryActorTypeInterface`, `DeliveryActorTypeInterface`, `DiagnosticsTelemetrySeverityInterface` | Legacy | Let a host use its own enums as input. AuditTrail and SecuritySignals accept their package enum or text, so a host passes text there | Unit | KEEP |
| `AuditTrailActorTypeEnum`, `SecuritySignalActorTypeEnum`, `SecuritySignalSeverityEnum`, `BehaviorTraceActorTypeEnum`, `DiagnosticsTelemetryActorTypeEnum`, `DiagnosticsTelemetrySeverityEnum`, `AuthoritativeAuditRiskLevelEnum`, `DeliveryChannelEnum`, `DeliveryOperationTypeEnum`, `DeliveryStatusEnum` | Legacy | Known values of each domain | Unit | KEEP |

### Cursor reads

| Surface | Origin | Purpose and overlap | Protected by | Class |
|---|---|---|---|---|
| `{Domain}QueryInterface::find()` | Legacy | Sequential reading for exports and migration. Admin Query cannot replace it, because it reads by page and counts on every call | `ReadBoundaryTest`, Regression | KEEP |
| `BehaviorTraceQueryInterface::read()`, `DiagnosticsTelemetryQueryInterface::read()` | Legacy | Reading forward from a saved position | Unit, Regression, Integration | KEEP, C2 |
| `BehaviorTraceCursorDTO`, `DiagnosticsTelemetryCursorDTO` | Legacy | Position for `read()` | Same | KEEP, C2 |
| `{Domain}QueryDTO` | Legacy | Filters and cursor of `find()` | Unit, Regression | KEEP |
| `AuthoritativeAuditViewDTO`, `AuditTrailViewDTO`, `SecuritySignalsViewDTO`, `DeliveryOperationsViewDTO` | Legacy | Stored event, shared with Admin Query | Unit, Integration | KEEP |
| `AuthoritativeAuditQueryMysqlRepository`, `SecuritySignalsQueryMysqlRepository`, `DeliveryOperationsQueryMysqlRepository` | Legacy | MySQL reading | Unit, Regression, Integration | KEEP |
| `AuditTrailQueryMysqlRepository` | Legacy | MySQL reading | Same | REPLACE, C5 |
| `BehaviorTraceQueryMysqlRepository`, `DiagnosticsTelemetryQueryMysqlRepository` | Legacy | MySQL reading with a policy parameter | Same | REPLACE, C1 and C5 |

### Admin Query

| Surface | Origin | Purpose and overlap | Protected by | Class |
|---|---|---|---|---|
| `{Domain}AdminQueryInterface` | New | Pages with totals for administrative screens | Integration | KEEP |
| `{Domain}AdminQueryRequestDTO` | New | Filters and page. The differences between domains are Owner decisions recorded in the [Admin Query architecture](../architecture/ADMIN_QUERY_API_ARCHITECTURE.md#owner-decisions) | Unit | KEEP |
| `{Domain}AdminPageResultDTO` | New | Page of events owned by the package, so that no type of `maatify/php-persistence` is public. In BehaviorTrace and DiagnosticsTelemetry the item type changes with C1 | Unit | KEEP |
| `AuthoritativeAuditAdminQueryMysqlRepository`, `AuditTrailAdminQueryMysqlRepository`, `SecuritySignalsAdminQueryMysqlRepository`, `DeliveryOperationsAdminQueryMysqlRepository` | New | MySQL adapter that delegates the page mechanics | Unit, Integration | KEEP |
| `BehaviorTraceAdminQueryMysqlRepository`, `DiagnosticsTelemetryAdminQueryMysqlRepository` | New | The same, with a policy parameter | Unit, Integration | REPLACE, C1 |

### Exceptions

| Surface | Origin | Purpose and overlap | Protected by | Class |
|---|---|---|---|---|
| `EventLoggingExceptionInterface` | New | Marks every exception of the package | Unit | KEEP |
| `{Domain}InvalidArgumentException` | New | Invalid command or cursor query | Unit | KEEP |
| `{Domain}StorageException` | Legacy | Database failure, invalid row or failed encoding | Unit, Regression, Integration | REPLACE, C5 |
| `{Domain}AdminQueryInvalidArgumentException` | New | Invalid Admin Query request. It is separate from the exception above, so that a host can answer a wrong filter without catching recording errors | Unit | KEEP in AuthoritativeAudit, DiagnosticsTelemetry and DeliveryOperations; REPLACE in the others, C5 |
| `{Domain}AdminQueryExecutionException` | New | The pagination library rejects the configuration. It is a defect and not a database failure | Unit | Same as the row above |

### Construction and shared types

| Surface | Origin | Purpose and overlap | Protected by | Class |
|---|---|---|---|---|
| `{Domain}Factory::create()` | Legacy | One recorder, with an optional policy | `DomainFactoryTest` | KEEP |
| `{Domain}Factory::createWriter()` or `createLogger()` | Legacy | The same as the constructor of the writer | Only through `create()` | REMOVE, C4 |
| `EventLoggingProviderFactory::createDefault()` | Legacy | All recorders with default policies | `DomainFactoryTest`, Consumer Verification Harness | KEEP |
| `EventLoggingProvider` | Legacy | Typed access to the recorders, without routing | Same | KEEP |
| `EventLoggingBindings` | Legacy | Optional container definitions. They do not cover Admin Query, and adding it later is compatible | `EventLoggingBindingsTest` | KEEP |
| `MetadataSanitizer`, `UrlSanitizer` | Legacy | Redaction that a host can also call. The open requirement about one-time codes in the [testing strategy](../testing/TESTING_STRATEGY.md) may change the first one | Unit | KEEP |

Types marked `@internal` are not public API and need no classification. C1 changes the two row mappers that take a policy.

## Differences that must stay

- AuthoritativeAudit fails closed, writes to an outbox and accepts no fallback logger. No decision above brings it closer to the other domains.
- Each domain keeps its own exceptions, filters and DTOs. The proposed names are the same, but nothing is shared.
- Cursor reads and Admin Query stay separate.

## Work after the decisions

Each accepted decision becomes a separate pull request with its tests, the affected documents and a `CHANGELOG.md` entry. C4 goes before C3, so that methods which are about to be removed are not renamed first. C5 goes last, because C1 and C3 replace some of the same classes.

The final decisions are recorded here, and this document is retired when the phase ends and the Package Reference describes the result.
