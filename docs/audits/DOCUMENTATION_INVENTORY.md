# Documentation Inventory

This document lists every Markdown file that the package owns and what each one is for. Update it in the same pull request that adds, removes or changes the role of a document.

- **Current:** needed to understand, use, operate, test, secure or maintain the package.
- **Future:** holds approved work that is not implemented and has no other home.

| Path | Role | What it owns |
|---|---|---|
| `./README.md` | Current | Overview and entry point |
| `./EVENT_LOGGING_PACKAGE_REFERENCE.md` | Current | The public contract |
| `./docs/guides/USAGE_GUIDE.md` | Current | How to use the package |
| `./schema/README.md` | Current | Index of the SQL files and tables |
| `./CHANGELOG.md` | Current | Changes that affect a consumer, and what to do about them |
| `./SECURITY.md` | Current | How to report a vulnerability |
| `./CONTRIBUTING.md` | Current | How to contribute, and the rules for examples |
| `./CODE_OF_CONDUCT.md` | Current | Community conduct |
| `./AGENTS.md` | Current | Activates the pinned standards, and the rules that only this project has |
| `./TESTING_STRATEGY.md` | Current | Gates, and what the tests must prove |
| `./docs/architecture/LOGGING_ARCHITECTURE.md` | Current | Responsibilities, construction, isolation, and where a failure stops |
| `./docs/architecture/LOGGING_DOMAIN_RULES.md` | Current | How to choose a domain, and what an event may contain |
| `./docs/architecture/AUTHORITATIVE_AUDIT_PIPELINE.md` | Current | The outbox, the log, and the worker between them |
| `./docs/architecture/STORAGE_AND_SCHEMA.md` | Current | Design rules for storage |
| `./docs/architecture/PRIMITIVE_READ_QUERY_SUPPORT_DESIGN.md` | Current | Design of cursor reads |
| `./docs/architecture/ADMIN_QUERY_API_ARCHITECTURE.md` | Current | Design of Admin Query and of the reports, and the Owner decisions about Admin Query |
| `./docs/decisions/DECISIONS_INDEX.md` | Current | Index of the Decision Records |
| `./docs/decisions/EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md` | Current | Superseded by EL-DEC-008 |
| `./docs/decisions/EL-DEC-002-MULTI-CAPABILITY-SOURCE-TOPOLOGY.md` | Current | Layout of `src/` |
| `./docs/decisions/EL-DEC-003-INCREMENTAL-INTEGRATION-INTO-MAIN.md` | Current | Superseded decision about delivery. EL-DEC-004 keeps parts of it in force |
| `./docs/decisions/EL-DEC-004-SQUASH-DELIVERY-TO-MAIN.md` | Current | Squash merges and separate pull requests |
| `./docs/decisions/EL-DEC-005-STORED-AND-RETURNED-EVENTS.md` | Current | Event types and reading in BehaviorTrace and DiagnosticsTelemetry |
| `./docs/decisions/EL-DEC-006-STORAGE-WRITER-CONTRACT.md` | Current | Name and construction of the storage writers |
| `./docs/decisions/EL-DEC-007-EXTENSIBLE-CLASSES.md` | Current | Which classes a host can extend |
| `./docs/decisions/EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md` | Current | Contracts may change until the first Stable release, RC versions included |
| `./docs/decisions/EL-DEC-009-FIRST-RELEASE-SCOPE.md` | Current | What the first release needs. EL-DEC-017 replaces its list of later work |
| `./docs/decisions/EL-DEC-010-FAILURE-REPORT-CONTENT.md` | Current | What a failure report contains |
| `./docs/decisions/EL-DEC-011-REASON-OF-A-REJECTED-EVENT.md` | Current | The reason in the report of a rejected event |
| `./docs/decisions/EL-DEC-012-HOST-IDENTIFIERS-AS-TEXT.md` | Current | Type of the actor, entity, subject and target IDs |
| `./docs/decisions/EL-DEC-013-READ-IN-ALL-DOMAINS.md` | Current | Which domains can read events forward from a saved position |
| `./docs/decisions/EL-DEC-014-ARGUMENT-ORDER-OF-RECORD.md` | Current | Order of the arguments of `record()` and of the command constructors |
| `./docs/decisions/EL-DEC-015-REQUEST-CONTEXT.md` | Current | How the events of one request share their request data |
| `./docs/decisions/EL-DEC-016-EVENT-READERS.md` | Current | How a host gets the read methods of a domain |
| `./docs/decisions/EL-DEC-017-NOTHING-MOVES-PAST-THE-FIRST-RELEASE.md` | Current | The rest of the work before the first release, and its order |
| `./docs/decisions/EL-DEC-018-OUTBOX-WORKER.md` | Current | How AuthoritativeAudit events get from the outbox to the log |
| `./docs/decisions/EL-DEC-019-REPORTS.md` | Current | Counts, trends and summaries of the stored events |
| `./docs/decisions/EL-DEC-020-ARCHIVING-AND-RETENTION.md` | Current | Moving old events to an archive, reading them there, and deleting events |
| `./docs/audits/DOCUMENTATION_INVENTORY.md` | Current | This list, which `AGENTS.md` §5 requires |
| `./docs/architecture/DEFERRED_SCOPE.md` | Future | Capabilities that are still missing before the first release, and what always belongs to the host |
| `./docs/roadmap/ADMIN_QUERY_API_ROADMAP.md` | Future | Phases 5 and 6 of Admin Query. Phase 5 is complete. EL-DEC-017 requires both before the first release |
| `./docs/blueprints/PRE_RC_RELEASE_CLOSURE_SEQUENCE.md` | Future | The mandatory work before the first release |

## Before a document is deleted

No file is deleted because a date or a release has passed. Each deletion needs both of these, in the same pull request:

- a check of the whole file, as `AGENTS.md` §5 requires, which shows that every rule, decision and commitment that still applies has another owner;
- the correction of every reference to the file in the documents that remain.

Git keeps the deleted files, so this inventory does not list them.

### Release closure sequence

It stays, and publishing a release does not retire it. When the release closure is finished, its retirement is assessed. It can be deleted only after its lasting rules, decisions and remaining commitments have another owner. These documents depend on it today:

- the [testing strategy](../../TESTING_STRATEGY.md#before-the-first-release) leaves the full list of the release gate to it;
- [EL-DEC-009](../decisions/EL-DEC-009-FIRST-RELEASE-SCOPE.md) and [EL-DEC-017](../decisions/EL-DEC-017-NOTHING-MOVES-PAST-THE-FIRST-RELEASE.md) leave the progress of the required work to it;
- EL-DEC-003 and EL-DEC-004 name it as mandatory.

## Outside this inventory

- **Pinned engineering standards:** everything under `docs/php-engineering-standards/`. The [Manifest](https://github.com/Maatify/php-event-logging/blob/main/docs/php-engineering-standards/STANDARDS_MANIFEST.md) lists the files, and only an adoption or upgrade may change them.
- **Pinned Operational Skills:** everything under `.agents/` and `.claude/`. The Manifest lists the files, and they follow the same rule.
- **`./llms.txt`:** entry point for AI consumers. It has no `.md` extension and is not a contract. It stays.
- **`./LICENSE`:** proprietary license, with the text that EL-DEC-009 names.
