# Pre-RC Contract Classification Matrix

- **Status:** Proposed. The Owner has not decided the changes below, and none of them is implemented.
- **Role:** Companion of the [Consolidation Blueprint](PRE_RC_CONTRACT_SURFACE_CONSOLIDATION_BLUEPRINT.md): the deliverable of its Step 1, the result of its Steps 2 to 6, and the input for the Owner gate in Step 7
- **Reviewed state:** `main` at `babfbbb8d00aa1a9b2de00ec63d7631833b50afa`

This document classifies every public type of the package, and the internal types that affect its behavior, as `KEEP`, `REMOVE` or `REPLACE`. The [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#3-public-runtime-api-inventory) lists the public types and owns their current contract. `{Domain}` stands for each of the six domains unless a row names some of them.

## How to read the classes

- **KEEP:** the contract stays as it is, including its signature, its types and the values it returns.
- **REPLACE:** the capability stays, but the contract changes, under the same name or a new one.
- **REMOVE:** the member goes away without a successor.

`REPLACE` and `REMOVE` name the decisions that cause them. The [matrix](#matrix) shows the result if every recommendation is accepted. It does not show other combinations: one member can depend on several decisions, so rejecting one of them does not make it `KEEP`. For example, if C4 is rejected and C3 is accepted, `createLogger()` stays but returns a different interface.

The actual answers of the Owner decide the final classes and the scope of each pull request. Both are settled in Step 7 of the Blueprint, before any Runtime change. If the Owner chooses a combination that this document does not describe, its design needs approval in that step first.

A change behind an unchanged contract is an internal change and is listed only in the [internal artifacts](#internal-artifacts).

## Evidence

- **Origin.** "Legacy" means that a class of the same name is in `maatify/event-logging` `v1.0.0`, commit `9f15eab7840940898e420bffde9e491e8d800139`, which is part of this repository's history. "New" means that it was added later. The [Phase 1 inventory](../audits/ADMIN_QUERY_PHASE_1_RUNTIME_COMPATIBILITY_INVENTORY.md) records the legacy signatures and SQL of the cursor reads. The origin is evidence only: under [EL-DEC-001](../decisions/EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md) the legacy surface is not a compatibility target.
- **Paths.** A type is at `src/{Domain}/{Namespace}/{Type}.php`. Each table names the namespace.
- **Tests.** The Unit test of a type is at the same path under `tests/Unit/` with the suffix `Test`. "Unit" means that test. Other tests are named.
- **Use.** The search covered `src/`, `tests/`, `examples/` and the consumer documentation. Host repositories were not searched. The Owner states that nobody uses this package yet.

## Decisions for the Owner

| ID | Question | Recommendation |
|---|---|---|
| C1-A | Should BehaviorTrace and DiagnosticsTelemetry use a separate type for the event to store? | Yes |
| C1-B | Should these two domains return the stored actor type and severity without applying the policy? | Yes |
| C1-C | If C1-A and C1-B are accepted, should the returned event be flat, as in the other four domains, or keep its nested `context`? | Flat |
| C1-D | Should the policies of these two domains return text instead of objects? | No, keep their methods |
| C2 | Should `read()` stay in these two domains? | Yes. Only the type of the event it returns follows C1 |
| C3 | Should all domains use one name for the interface that stores events? | Yes, `Writer` and `write()` |
| C4 | Should the factories keep a public method that builds only the writer? | Remove it |
| C5 | Should the remaining open MySQL classes and exceptions become `final`? | Yes |

### C1: Event DTOs with two roles

`BehaviorTraceEventDTO` and `DiagnosticsTelemetryEventDTO` are used both to store an event and to return it. The other four domains have separate types. This causes two independent problems:

1. **An invented ID.** The recorder must set `id` to 0, because an event has no database ID before it is stored. The type therefore allows a value that no stored event has.
2. **Reading can change stored values.** The row mapper passes the stored actor type, and in DiagnosticsTelemetry also the severity, through the write policy.
   - With the default policies, a stored actor type `partner` is returned as `PARTNER` and a stored severity `notice` as `NOTICE`. SecuritySignals returns the same values unchanged.
   - The package itself can store such a severity. The default policy uppercases text, but it keeps the case of a severity object. A severity object with the value `notice` is stored as `notice` and returned as `NOTICE`.
   - A host with its own policy must also give it to every query class, and `EventLoggingBindings` cannot do that.

The second behavior is not a defect against the current contract. The Package Reference and the [Admin Query architecture](../architecture/ADMIN_QUERY_API_ARCHITECTURE.md) describe it, and BehaviorTrace and DiagnosticsTelemetry were approved with it. C1-B therefore proposes to change an approved rule.

**C1-A, a separate type for storing.** `{Domain}RecordDTO` holds the event to store, without an ID, and the writer interface accepts it. Reading does not change: `find()`, `read()` and `paginate()` still return `{Domain}EventDTO` with its context, the same values and the same JSON. This solves only the first problem. Accepting C1-A alone is the smallest alternative.

**C1-B, reading without a policy.** It builds on C1-A. The returned event carries the stored text, so it needs a new type, `{Domain}ViewDTO`, in place of the `EventDTO`, whose context holds the actor type as an object of the write side. The query repositories and row mappers lose their policy parameter, so a policy exception can no longer come from reading. This solves the second problem.

**C1-C, shape of the returned event.** It applies only if C1-A and C1-B are accepted. It is a design choice that neither problem forces:

| Option | Effect on code and JSON | Assessment |
|---|---|---|
| Flat `ViewDTO` | `$event->context->occurredAt` becomes `$event->occurredAt`, and the JSON fields under `context` move to the top level | Recommended. All six domains return events of the same shape, and two extra public types disappear. It is the larger break |
| `ViewDTO` with a nested read-only context | The JSON keeps its shape: the same fields in the same places. Its values can still differ from today, because C1-B returns the stored text, such as `notice` instead of `NOTICE`. The context needs a new read-only type | Smaller break. The two domains stay different, and no reason for that is recorded |

**C1-D, return type of the policies.** This is also a choice. The methods can go on returning `BehaviorTraceActorTypeInterface`, `DiagnosticsTelemetryActorTypeInterface` and `DiagnosticsTelemetrySeverityInterface`, and the recorder takes their `value()`. Returning text would match the other domains, but it would break every custom policy without solving either problem. The recommendation is to keep the methods. With C1-B, only the duty to accept their own stored results ends.

**What does not change.** Whatever the Owner decides here, these rules of recording stay as they are, unless the Owner approves a specific change:

- normalization by the policy, including the different treatment of severity text and severity objects;
- validation of commands, text limits, metadata redaction and the metadata size limit;
- the fail-open boundary and its reports;
- the stored columns and values.

### C2: `read()` and its cursor DTOs

`read()` returns events from the oldest to the newest, starting after a cursor. `find()` returns only the newest first, so it cannot continue forward from a saved position. `read()` is therefore not a duplicate. Example 11 and the Usage Guide show it, and Unit, Regression and Integration tests cover it.

Only two domains have it, it accepts no filters, and its default limit is 100 instead of 50. No document gives a reason for these differences.

**Recommendation:** keep the method with its direction, cursor, default limit and lazy reading. This does not fix the type of the returned event, which changes if C1-B is accepted. Removing it would lose a capability. Adding it to the other four domains later would add a method to a public interface, so it is a compatible change for callers but not for a host that implements the interface. If the Owner expects that need, it is cheaper to add it before the first release.

### C3: Names of the storage interfaces

| Domain | Interface | Method | Factory method |
|---|---|---|---|
| AuthoritativeAudit | `AuthoritativeAuditOutboxWriterInterface` | `write()` | `createWriter()` |
| BehaviorTrace | `BehaviorTraceWriterInterface` | `write()` | `createWriter()` |
| AuditTrail, SecuritySignals, DiagnosticsTelemetry | `{Domain}LoggerInterface` | `write()` | `createLogger()` |
| DeliveryOperations | `DeliveryOperationsLoggerInterface` | `log()` | `createLogger()` |

In the five fail-open domains these interfaces do the same work, so the differences carry no meaning. "Logger" is also easy to confuse with the PSR-3 logger that the same factories accept.

**Proposed replacement:** `{Domain}WriterInterface::write()` and `{Domain}WriterMysqlRepository` in all five fail-open domains. The first constructor parameter of the four affected recorders gets the new type, and in AuditTrail and SecuritySignals its name changes from `$logger` to `$writer`. AuthoritativeAudit keeps `OutboxWriter`, because that name states a real difference: it writes to the outbox inside the caller's transaction.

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

The class assumes that every recommendation above is accepted. See [how to read the classes](#how-to-read-the-classes) for other answers.

### Recording

Namespaces: `Service`, `Command`, `DTO`, `Repository` and `Repository\Mysql`. Contract: Package Reference §6 and §7. Usage: Usage Guide, "Record an authoritative audit event" and "Record in the other domains".

Tests for the whole group: `RecorderInputHandlingTest`, `DomainFactoryTest`, and on real MySQL `RecorderToMysqlTest` and `{Domain}RepositoryTest`.

| Surface | Origin | Used by | Reason and overlap | Class and effect |
|---|---|---|---|---|
| `{Domain}Recorder::record()` | Legacy | Host, example 04 | Takes separate arguments. In the fail-open domains it also catches invalid input, which `recordCommand()` cannot do because the command is constructed before the call | KEEP |
| `{Domain}Recorder::recordCommand()` | Legacy | `record()`. Examples 03 to 08 and 13 | One implementation for both ways | KEEP |
| Constructors of `AuthoritativeAuditRecorder` and `BehaviorTraceRecorder` | Legacy | Factory. BehaviorTrace also in example 02 | Manual wiring | KEEP. A custom BehaviorTrace writer passed here changes with its interface under C1-A |
| Constructors of `AuditTrailRecorder`, `SecuritySignalsRecorder`, `DiagnosticsTelemetryRecorder`, `DeliveryOperationsRecorder` | Legacy | Factory, examples 12 and 13 | Manual wiring | REPLACE, C3: type of the first parameter, in two domains also its name |
| `RecordAuthoritativeAuditCommand`, `RecordAuditTrailCommand`, `RecordSecuritySignalCommand`, `RecordBehaviorTraceCommand`, `RecordDiagnosticsTelemetryCommand`, `RecordDeliveryOperationCommand` | Legacy | Recorder. Examples 03 to 08 and 13 | Input of one event, validated on construction. The singular names are intentional | KEEP |
| `AuthoritativeAuditOutboxWriteDTO`, `AuditTrailRecordDTO`, `SecuritySignalRecordDTO`, `DeliveryOperationRecordDTO` | Legacy | Recorder, writer | Event to store | KEEP |
| `BehaviorTraceEventDTO`, `DiagnosticsTelemetryEventDTO` | Legacy | Recorder, writer, row mapper, query and Admin Query classes | Event to store and stored event in one type | REPLACE, C1-A to C1-C: `{Domain}RecordDTO` for storing and `{Domain}ViewDTO` for reading |
| `BehaviorTraceContextDTO`, `DiagnosticsTelemetryContextDTO` | Legacy | Recorder, row mapper, both `EventDTO`s. Example 11 and the Usage Guide read it | Nested part of these events | REPLACE, C1-A to C1-C: its fields move into the two new types |
| `AuthoritativeAuditOutboxWriterInterface` | Legacy | Recorder, factory | Outbox inside the caller's transaction | KEEP |
| `BehaviorTraceWriterInterface` | Legacy | Recorder, factory | It has the target name already | REPLACE, C1-A: `write()` accepts the `RecordDTO`. Custom writers must change |
| `DiagnosticsTelemetryLoggerInterface` | Legacy | Recorder, factory | The same role under another name | REPLACE, C1-A and C3 |
| `AuditTrailLoggerInterface`, `SecuritySignalsLoggerInterface`, `DeliveryOperationsLoggerInterface` | Legacy | Recorder, factory | The same role under another name | REPLACE, C3: new name, and `write()` instead of `log()` in DeliveryOperations |
| `AuthoritativeAuditOutboxWriterMysqlRepository` | Legacy | Factory | MySQL storage | REPLACE, C5 |
| `BehaviorTraceWriterMysqlRepository` | Legacy | Factory, example 02 | MySQL storage | REPLACE, C1-A and C5 |
| `DiagnosticsTelemetryLoggerMysqlRepository` | Legacy | Factory | MySQL storage | REPLACE, C1-A, C3 and C5 |
| `AuditTrailLoggerMysqlRepository`, `SecuritySignalsLoggerMysqlRepository`, `DeliveryOperationsLoggerMysqlRepository` | Legacy | Factory. AuditTrail also in examples 12 and 13 | MySQL storage | REPLACE, C3 and C5 |

### Policies and value types

Namespaces: `Service` and `Enum`. Contract: Package Reference §6 and §13. Usage: Usage Guide, "Use your own policy", and example 12. Tests for the whole group: `{Domain}DefaultPolicyTest`, `{Domain}RecorderTest` and `DomainFactoryTest`.

| Surface | Origin | Used by | Reason and overlap | Class and effect |
|---|---|---|---|---|
| `AuthoritativeAuditPolicyInterface`, `AuditTrailPolicyInterface`, `SecuritySignalsPolicyInterface`, `DeliveryOperationsPolicyInterface` | Legacy | Recorder, factory | Extension point for recording rules | KEEP |
| `BehaviorTracePolicyInterface`, `DiagnosticsTelemetryPolicyInterface` | Legacy | Recorder, factory, both query classes, row mapper | The same extension point, which also runs during reading. `ReadBoundaryTest` proves that its exceptions pass through | REPLACE, C1-B: the methods stay, but reading no longer calls them. Existing implementations still work |
| `{Domain}DefaultPolicy` | Legacy | Recorder. In two domains also the query classes | Default rules, open for extension | KEEP |
| `AuthoritativeAuditActorTypeInterface`, `BehaviorTraceActorTypeInterface`, `DiagnosticsTelemetryActorTypeInterface`, `DeliveryActorTypeInterface`, `DiagnosticsTelemetrySeverityInterface` | Legacy | Commands, policy | Let a host use its own enums as input. AuditTrail and SecuritySignals accept their package enum or text, so a host passes text there | KEEP |
| `AuditTrailActorTypeEnum`, `SecuritySignalActorTypeEnum`, `SecuritySignalSeverityEnum`, `BehaviorTraceActorTypeEnum`, `DiagnosticsTelemetryActorTypeEnum`, `DiagnosticsTelemetrySeverityEnum`, `AuthoritativeAuditRiskLevelEnum`, `DeliveryChannelEnum`, `DeliveryOperationTypeEnum`, `DeliveryStatusEnum` | Legacy | Commands, policy, recorder | Known values of each domain | KEEP |

### Cursor reads

Namespaces: `Repository`, `Repository\Mysql`, `Criteria` and `DTO`. Contract: Package Reference §8 and §10. Usage: Usage Guide, "Read by cursor", and example 11. Tests for the whole group: `{Domain}QueryMysqlRepositoryRegressionTest`, `FetchFailureContractTest`, and on real MySQL `ReadBoundaryTest` and `{Domain}RepositoryTest`.

| Surface | Origin | Used by | Reason and overlap | Class and effect |
|---|---|---|---|---|
| `AuthoritativeAuditQueryInterface`, `AuditTrailQueryInterface`, `SecuritySignalsQueryInterface`, `DeliveryOperationsQueryInterface` | Legacy | Bindings, host | `find()` reads in sequence for exports and migration. Admin Query cannot replace it, because it reads by page and counts on every call | KEEP |
| `BehaviorTraceQueryInterface::find()`, `DiagnosticsTelemetryQueryInterface::find()` | Legacy | Same | Same | REPLACE, C1-B and C1-C: type and values of the returned events |
| `BehaviorTraceQueryInterface::read()`, `DiagnosticsTelemetryQueryInterface::read()` | Legacy | Host, example 11. `ArchitectureTest` requires both | Reads forward from a saved position, which `find()` cannot do | REPLACE, C1-B and C1-C: type and values of the returned events. C2 keeps everything else |
| `BehaviorTraceCursorDTO`, `DiagnosticsTelemetryCursorDTO` | Legacy | `read()`, example 11 | Position for `read()` | KEEP, C2 |
| `{Domain}QueryDTO` | Legacy | `find()` | Filters and cursor | KEEP |
| `AuthoritativeAuditViewDTO`, `AuditTrailViewDTO`, `SecuritySignalsViewDTO`, `DeliveryOperationsViewDTO` | Legacy | Row mapper, both ways to read | Stored event | KEEP |
| `AuthoritativeAuditQueryMysqlRepository`, `SecuritySignalsQueryMysqlRepository`, `DeliveryOperationsQueryMysqlRepository` | Legacy | Bindings, host | MySQL reading | KEEP |
| `AuditTrailQueryMysqlRepository` | Legacy | Bindings, example 11 | MySQL reading | REPLACE, C5 |
| `BehaviorTraceQueryMysqlRepository`, `DiagnosticsTelemetryQueryMysqlRepository` | Legacy | Bindings. BehaviorTrace also in example 11 | MySQL reading with an optional policy | REPLACE, C1-B, C1-C and C5: no policy parameter, new returned type |

### Admin Query

Namespaces as for cursor reads. Contract: Package Reference §9. Usage: Usage Guide, "Read pages", and examples 09 and 10. Tests for the whole group: Unit, `ReadBoundaryTest` and `{Domain}AdminQueryMysqlRepositoryTest` on real MySQL. DeliveryOperations also has `DeliveryOperationsAdminQueryRegressionGateTest`.

| Surface | Origin | Used by | Reason and overlap | Class and effect |
|---|---|---|---|---|
| `AuthoritativeAuditAdminQueryInterface`, `AuditTrailAdminQueryInterface`, `SecuritySignalsAdminQueryInterface`, `DeliveryOperationsAdminQueryInterface` | New | Host | Pages with totals for administrative screens | KEEP |
| `BehaviorTraceAdminQueryInterface`, `DiagnosticsTelemetryAdminQueryInterface` | New | Host | Same | REPLACE, C1-B and C1-C: type and values of the returned events |
| `{Domain}AdminQueryRequestDTO` | New | Repository, descriptor builder | Filters and page | KEEP |
| `AuthoritativeAuditAdminPageResultDTO`, `AuditTrailAdminPageResultDTO`, `SecuritySignalsAdminPageResultDTO`, `DeliveryOperationsAdminPageResultDTO` | New | Repository, host | Page owned by the package, so that no type of `maatify/php-persistence` is public | KEEP |
| `BehaviorTraceAdminPageResultDTO`, `DiagnosticsTelemetryAdminPageResultDTO` | New | Repository, host | Same | REPLACE, C1-B and C1-C: type and JSON of `items`. The page fields stay |
| `AuthoritativeAuditAdminQueryMysqlRepository`, `AuditTrailAdminQueryMysqlRepository`, `SecuritySignalsAdminQueryMysqlRepository`, `DeliveryOperationsAdminQueryMysqlRepository` | New | Host. Examples 09 and 10 | MySQL adapter | KEEP |
| `BehaviorTraceAdminQueryMysqlRepository`, `DiagnosticsTelemetryAdminQueryMysqlRepository` | New | Host | The same with an optional policy | REPLACE, C1-B and C1-C: no policy parameter, new returned type |

Review of the points that Step 4 of the Blueprint names:

| Point | Finding | Class |
|---|---|---|
| Filters | They differ between domains by the [Owner decisions](../architecture/ADMIN_QUERY_API_ARCHITECTURE.md#owner-decisions) about ID filters, DeliveryOperations columns and narrower filters | KEEP |
| Null state | Only DeliveryOperations has `nullStateFilters`, from a fixed list of fields. It separates SQL `NULL` from a JSON null in `metadataFilters` | KEEP |
| Sorting | The request accepts only `occurred_at`. The repositories also list `id`, because the pagination library requires the tie-breaker in its list. A caller cannot reach it: the request replaces every other key | KEEP |
| Page metadata | The same ten fields in every domain, copied from the result of the library | KEEP |
| Items | The same type and row mapper as cursor reads, so there is no second item contract | KEEP. The type itself changes with C1-B and C1-C |
| Overlap with cursor reads | Different purpose: pages and totals against sequential reading | KEEP |
| Delegation | `PdoPaginator` owns page limits, counting, order and offset. The package owns filters, SQL, mapping and exceptions | KEEP |

### Exceptions

Namespace: `Exception`. Contract: Package Reference §11. Tests for the whole group: `EventLoggingExceptionInterfaceTest`, Unit tests of the types that raise them, and `ReadBoundaryTest`. Examples: 03 catches the storage exception.

| Surface | Origin | Used by | Reason and overlap | Class and effect |
|---|---|---|---|---|
| `EventLoggingExceptionInterface` | New | Every exception of the package | One type to catch them | KEEP |
| `{Domain}InvalidArgumentException` | New | Commands, `{Domain}QueryDTO`, the AuthoritativeAudit recorder | Invalid command or cursor query | KEEP |
| `{Domain}StorageException` | Legacy | Writers and both ways to read | Database failure, invalid row or failed encoding | REPLACE, C5 |
| `AuthoritativeAuditAdminQueryInvalidArgumentException`, `DiagnosticsTelemetryAdminQueryInvalidArgumentException`, `DeliveryOperationsAdminQueryInvalidArgumentException` | New | `{Domain}AdminQueryRequestDTO` | Separate from the exception above, so that a host can answer a wrong filter without catching recording errors | KEEP |
| `AuditTrailAdminQueryInvalidArgumentException`, `SecuritySignalsAdminQueryInvalidArgumentException`, `BehaviorTraceAdminQueryInvalidArgumentException` | New | Same | Same | REPLACE, C5 |
| `AuthoritativeAuditAdminQueryExecutionException`, `DiagnosticsTelemetryAdminQueryExecutionException`, `DeliveryOperationsAdminQueryExecutionException` | New | Admin Query repository | The pagination library rejects the configuration. It is a defect and not a database failure | KEEP |
| `AuditTrailAdminQueryExecutionException`, `SecuritySignalsAdminQueryExecutionException`, `BehaviorTraceAdminQueryExecutionException` | New | Same | Same | REPLACE, C5 |

### Construction and shared types

Paths: `src/{Domain}/Factory/`, `src/Factory/`, `src/Facade/`, `src/Adapter/` and `src/Common/`. Contract: Package Reference §3 and §5. Usage: Usage Guide, "Create the recorders".

| Surface | Origin | Used by | Tests | Reason and overlap | Class and effect |
|---|---|---|---|---|---|
| `{Domain}Factory::create()` | Legacy | Provider factory, host | `DomainFactoryTest` | One recorder with an optional policy | KEEP |
| `{Domain}Factory::createWriter()` or `createLogger()` | Legacy | Only `create()` of the same factory | Only through `create()` | The same as the constructor of the writer | REMOVE, C4: a host calls that constructor |
| `EventLoggingProviderFactory::createDefault()` | Legacy | Bindings, examples 01 and 03 to 08 | `DomainFactoryTest`, Consumer Verification Harness | All recorders with default policies | KEEP |
| `EventLoggingProvider` | Legacy | Provider factory, bindings, example 01 | `ArchitectureTest`, Consumer Verification Harness | Typed access to the recorders, without routing | KEEP |
| `EventLoggingBindings` | Legacy | Host, example 14 | `EventLoggingBindingsTest`, Consumer Verification Harness | Optional container definitions. They do not cover Admin Query, and adding it later is compatible | KEEP |
| `MetadataSanitizer` | Legacy | The five fail-open recorders | `MetadataSanitizerTest` | Redaction that a host can also call. The open requirement about one-time codes in the [testing strategy](../../TESTING_STRATEGY.md) may change it | KEEP |
| `UrlSanitizer` | Legacy | AuditTrail recorder | `UrlSanitizerTest` | Same | KEEP |

### Internal artifacts

These types are marked `@internal` and are not public API. They are listed because they carry behavior that the contracts above promise. All of them are new.

| Artifact | Behavior | Tests | Class and effect |
|---|---|---|---|
| `{Domain}\Builder\{Domain}AdminQueryDescriptorBuilder` | Trusted SQL of a page. The filtered count and the rows share one set of conditions and parameters | `{Domain}AdminQueryDescriptorBuilderTest`, and the Integration tests of Admin Query | KEEP |
| Row mappers of AuthoritativeAudit, AuditTrail, SecuritySignals and DeliveryOperations, in `{Domain}\Mapper` | One stored row to one returned event, for both ways to read | `{Domain}RowMapperTest`, `RowMapperContractTest` | KEEP |
| `BehaviorTraceRowMapper`, `DiagnosticsTelemetryRowMapper` | The same, with the write policy | Same | REPLACE, C1-B and C1-C: new returned type, no policy |
| `Common\Repository\Mysql\RowReader`, `Exception\RowHydrationException` | Strict conversion of columns. The repositories translate the exception | `RowMapperContractTest` | KEEP |
| `Common\Repository\Mysql\StatementExecutor` | Detects failures in every PDO error mode | `StatementExecutorTest`, `FetchFailureContractTest` | KEEP |
| `Common\DateTimeFormat`, `Common\TextLimiter`, `Common\FailOpenReporter` | UTC storage and date format, text limits, reports to the fallback logger | `RecorderToMysqlTest`, `RecorderInputHandlingTest` | KEEP |

## Differences that must stay

- AuthoritativeAudit fails closed, writes to an outbox and accepts no fallback logger. No decision above brings it closer to the other domains.
- Each domain keeps its own exceptions, filters and DTOs. The proposed names are the same, but nothing is shared.
- Cursor reads and Admin Query stay separate.

## After the decisions

### Where a decision is recorded

This matrix is temporary, so it must not be the only place that holds a decision or its reason. For each answer of the Owner, before or together with the change that relies on it:

1. **Material decisions** get a Decision Record in `docs/decisions/` and an entry in the [Decision Index](../decisions/DECISIONS_INDEX.md), as the pinned [Decision Governance Standard](../php-engineering-standards/standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md) §2 to §4 requires. The record holds the reason and the rejected alternatives. C1 and C3 change public extension and integration contracts, so they need one if they are accepted. The other answers are measured against §2 when the Owner gives them. A detail inside an accepted decision needs no record of its own.
2. **The current contract** moves to the Package Reference, and the design rules to the architecture document that owns them. If C1-B is accepted, its record also names the rule that it changes in the Admin Query architecture.
3. **Every breaking change** gets an entry in `CHANGELOG.md` that tells a host what to change.
4. **The Blueprint** notes that Step 7 has passed for that decision.

No record is created before the Owner decides. This document is retired only after every answer has reached these places.

### How the changes are delivered

The table assumes that every recommendation is accepted. Step 7 adjusts it to the actual answers. Each accepted decision is one pull request that leaves no mixed state in `main`. The accepted parts of C1 belong together, because they change the same types.

| Order | Decision | Changes in the same pull request |
|---|---|---|
| 1 | C4 | Six factories, Package Reference §5 |
| 2 | C1 | In both domains: DTOs, writer, recorder, row mapper, both query repositories, page result and policy documentation. Their Unit, Regression and Integration tests, including the tests of a policy that throws while reading. Example 11, Usage Guide, Package Reference §3, §7, §8, §10 and §11, Admin Query architecture, cursor read design |
| 3 | C3 | Interface, MySQL class, recorder constructor and factory of four domains, with their tests. Examples 12 and 13, Package Reference §3 and §7 |
| 4 | C5 | 21 classes, Package Reference §13 |

C4 goes before C3, so that methods which are about to be removed are not renamed first. C5 goes last, because C1 and C3 replace some of the same classes. C2 needs no Runtime change. If the Owner answers it differently, removing or extending `read()` needs its own approved scope, and accepting C1 does not authorize it.
