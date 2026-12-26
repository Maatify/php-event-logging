# Repository Decision Index

This is the canonical current-state discovery surface for durable engineering decisions in `Maatify/php-event-logging`, as required by the pinned [Decision Governance Standard](https://github.com/Maatify/php-event-logging/blob/fea06a0c6cc417337e16d8c840b17aed5e82d9be/docs/php-engineering-standards/standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md).

| Decision ID | Title | Status | Scope / Concern | Decision Record | Canonical Contract / Current Owner | Supersedes | Superseded By |
|---|---|---|---|---|---|---|---|
| EL-DEC-001 | Pre-release contract freedom | SUPERSEDED | Public contract compatibility before the first versioned release | [EL-DEC-001](EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md) | [EL-DEC-008](EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md) | — | EL-DEC-008 |
| EL-DEC-002 | Multi Capability source topology | ACTIVE | Layout and namespaces of `src/` | [EL-DEC-002](EL-DEC-002-MULTI-CAPABILITY-SOURCE-TOPOLOGY.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) §3 | — | — |
| EL-DEC-003 | Incremental integration into `main` | SUPERSEDED | How the pre-RC work reaches `main` | [EL-DEC-003](EL-DEC-003-INCREMENTAL-INTEGRATION-INTO-MAIN.md) | [EL-DEC-004](EL-DEC-004-SQUASH-DELIVERY-TO-MAIN.md) | — | EL-DEC-004 |
| EL-DEC-004 | Squash delivery to `main` | ACTIVE | How the pre-RC work reaches `main` | [EL-DEC-004](EL-DEC-004-SQUASH-DELIVERY-TO-MAIN.md) | The record itself; the pinned GitHub Phase Stack Workflow for merge gates | EL-DEC-003 | — |
| EL-DEC-005 | Separate types for stored and returned events | ACTIVE | Event types and reading contract of BehaviorTrace and DiagnosticsTelemetry | [EL-DEC-005](EL-DEC-005-STORED-AND-RETURNED-EVENTS.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) | — | — |
| EL-DEC-006 | One storage writer contract | ACTIVE | Name and construction of the storage writers | [EL-DEC-006](EL-DEC-006-STORAGE-WRITER-CONTRACT.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) | — | — |
| EL-DEC-007 | Which classes a host can extend | ACTIVE | Inheritance of the public classes | [EL-DEC-007](EL-DEC-007-EXTENSIBLE-CLASSES.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) | — | — |
| EL-DEC-008 | Contract freedom until the first Stable release | ACTIVE | Public contract compatibility before the first Stable release | [EL-DEC-008](EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) | EL-DEC-001 | — |
| EL-DEC-009 | Scope of the first release | ACTIVE | What the first release needs and what moves to a later one | [EL-DEC-009](EL-DEC-009-FIRST-RELEASE-SCOPE.md) | The record itself for the scope; the [release closure sequence](../blueprints/PRE_RC_RELEASE_CLOSURE_SEQUENCE.md) for the progress | — | EL-DEC-011 (required item 1, in part), EL-DEC-013 (later item 3), EL-DEC-017 (all other later items, second and third consequence) |
| EL-DEC-010 | Content of failure reports | ACTIVE | What a fail-open recorder reports, and responsibility for exceptions that reach the host | [EL-DEC-010](EL-DEC-010-FAILURE-REPORT-CONTENT.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) §7 | — | — |
| EL-DEC-011 | Reason of a rejected event | ACTIVE | When a failure report can contain the message of an exception | [EL-DEC-011](EL-DEC-011-REASON-OF-A-REJECTED-EVENT.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) §7 | EL-DEC-009 (required item 1, in part) | — |
| EL-DEC-012 | Host identifiers are text | ACTIVE | Type of the actor, entity, subject and target IDs | [EL-DEC-012](EL-DEC-012-HOST-IDENTIFIERS-AS-TEXT.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) §6 | — | — |
| EL-DEC-013 | `read()` in all six domains | ACTIVE | Which domains can read events forward from a saved position | [EL-DEC-013](EL-DEC-013-READ-IN-ALL-DOMAINS.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) §8 | EL-DEC-009 (later item 3) | — |
| EL-DEC-014 | One argument order for `record()` | ACTIVE | Order of the arguments of `record()` and of the command constructors | [EL-DEC-014](EL-DEC-014-ARGUMENT-ORDER-OF-RECORD.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) §6 | — | — |
| EL-DEC-015 | Request data given once | ACTIVE | How the events of one request share their request data | [EL-DEC-015](EL-DEC-015-REQUEST-CONTEXT.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) §6 | — | — |
| EL-DEC-016 | One reader for each domain | ACTIVE | How a host gets the read methods of a domain | [EL-DEC-016](EL-DEC-016-EVENT-READERS.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) §5 | — | EL-DEC-018 (last consequence) |
| EL-DEC-017 | Nothing moves past the first release | ACTIVE | What happens to the work that EL-DEC-009 moved to a later release | [EL-DEC-017](EL-DEC-017-NOTHING-MOVES-PAST-THE-FIRST-RELEASE.md) | The record itself for the scope; the [release closure sequence](../blueprints/PRE_RC_RELEASE_CLOSURE_SEQUENCE.md) for the progress | EL-DEC-009 (all later items except 3, second and third consequence) | — |
| EL-DEC-018 | Outbox worker | ACTIVE | How AuthoritativeAudit events get from the outbox to the log | [EL-DEC-018](EL-DEC-018-OUTBOX-WORKER.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) §10 | EL-DEC-016 (last consequence) | — |
| EL-DEC-019 | Reports for each domain | ACTIVE | How a host gets counts, trends and summaries of the stored events | [EL-DEC-019](EL-DEC-019-REPORTS.md) | [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md) §9 | — | — |

## Owner decisions recorded before this index

The Owner decisions about Admin Query were made before this index existed. The [Admin Query architecture](../architecture/ADMIN_QUERY_API_ARCHITECTURE.md#owner-decisions) records them, and they keep their authority under [AGENTS.md](https://github.com/Maatify/php-event-logging/blob/main/AGENTS.md) §2. They have no Decision IDs here. Check them during Decision Preflight for work on Admin Query.

Registering any of them as a Decision Record requires a separate Owner-approved scope.
