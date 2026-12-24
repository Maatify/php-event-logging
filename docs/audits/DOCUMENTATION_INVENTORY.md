# Documentation Inventory

This document lists every Markdown file that the package owns and what each one is for. Update it in the same pull request that adds, removes or changes the role of a document.

- **Current:** needed to understand, use, operate, test, secure or maintain the package.
- **Future:** holds approved work that is not implemented and has no other home.
- **Active plan:** needed until its phase closes.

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
| `./AGENTS.md` | Current | Rules for review and execution |
| `./TESTING_STRATEGY.md` | Current | Gates, what the tests must prove, and the open requirement about one-time codes and session secrets, which Phase D must classify before the first release |
| `./docs/architecture/LOGGING_ARCHITECTURE.md` | Current | Responsibilities, construction, isolation, and where a failure stops. It records that [issue #24](https://github.com/Maatify/php-event-logging/issues/24), the safe content of failure reports, must be settled before the first release |
| `./docs/architecture/LOGGING_DOMAIN_RULES.md` | Current | How to choose a domain, and what an event may contain |
| `./docs/architecture/AUTHORITATIVE_AUDIT_PIPELINE.md` | Current | The outbox and the log, and the requirements for a worker |
| `./docs/architecture/STORAGE_AND_SCHEMA.md` | Current | Design rules for storage. The minimum MySQL version is a pending decision |
| `./docs/architecture/PRIMITIVE_READ_QUERY_SUPPORT_DESIGN.md` | Current | Design of cursor reads |
| `./docs/architecture/ADMIN_QUERY_API_ARCHITECTURE.md` | Current | Design of Admin Query and its Owner decisions |
| `./docs/decisions/DECISIONS_INDEX.md` | Current | Index of the Decision Records |
| `./docs/decisions/EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md` | Current | Contracts may change until the first release |
| `./docs/decisions/EL-DEC-002-MULTI-CAPABILITY-SOURCE-TOPOLOGY.md` | Current | Layout of `src/` |
| `./docs/decisions/EL-DEC-003-INCREMENTAL-INTEGRATION-INTO-MAIN.md` | Current | Superseded decision about delivery. EL-DEC-004 keeps parts of it in force |
| `./docs/decisions/EL-DEC-004-SQUASH-DELIVERY-TO-MAIN.md` | Current | Squash merges and separate pull requests |
| `./docs/decisions/EL-DEC-005-STORED-AND-RETURNED-EVENTS.md` | Current | Event types and reading in BehaviorTrace and DiagnosticsTelemetry |
| `./docs/decisions/EL-DEC-006-STORAGE-WRITER-CONTRACT.md` | Current | Name and construction of the storage writers |
| `./docs/decisions/EL-DEC-007-EXTENSIBLE-CLASSES.md` | Current | Which classes a host can extend |
| `./docs/audits/DOCUMENTATION_INVENTORY.md` | Current | This list, which `AGENTS.md` §2.7 requires |
| `./docs/architecture/DEFERRED_SCOPE.md` | Future | Capabilities that may come later, and what always belongs to the host |
| `./docs/roadmap/ADMIN_QUERY_API_ROADMAP.md` | Future | Phases 5 and 6 of Admin Query. Neither is implemented, and Phase D of the closure sequence decides both |
| `./docs/blueprints/PRE_RC_RELEASE_CLOSURE_SEQUENCE.md` | Future | The mandatory work between this phase and the first release |
| `./docs/blueprints/PRE_RC_CONTRACT_SURFACE_CONSOLIDATION_BLUEPRINT.md` | Active plan | Steps 12 to 15 of the pre-RC consolidation |

## Before a document is deleted

No file is deleted because a date or a release has passed. Each deletion needs both of these, in the same pull request:

- a check of the whole file, as `AGENTS.md` §2.7 requires, which shows that every rule, decision and commitment that still applies has another owner;
- the correction of every reference to the file in the documents that remain.

Git keeps the deleted files, so this inventory does not list them.

### Consolidation Blueprint

It can be deleted when its phase closes. The roadmap and the closure sequence refer to it, and those references must be corrected then.

### Release closure sequence

It stays, and publishing a release does not retire it. When the release closure is finished, its retirement is assessed. It can be deleted only after its lasting rules, decisions and remaining commitments have another owner. These documents depend on it today:

- the [testing strategy](../../TESTING_STRATEGY.md#before-the-first-release) leaves the full list of the release gate to it, and the classification of the open requirement about secrets to its Phase D;
- [Storage and schema](../architecture/STORAGE_AND_SCHEMA.md#database) leaves the decision about the minimum MySQL version to its Phase D;
- the [Admin Query roadmap](../roadmap/ADMIN_QUERY_API_ROADMAP.md) takes from it the rule that Phases 5 and 6 come before the first release, unless the Owner decides otherwise;
- the Consolidation Blueprint, EL-DEC-003 and EL-DEC-004 name it as mandatory.

## Pending decisions named here

The contact address, the text of the license and the minimum MySQL version are pending decisions that affect the wording of documents. They are not the complete list of what is open before the first release. Issue #24 and the requirement about one-time codes and session secrets are separate security conditions, and Phase D of the closure sequence takes the full inventory. This inventory settles none of them.

## Outside this inventory

- **Pinned engineering standards:** everything under `docs/php-engineering-standards/`. The [Manifest](https://github.com/Maatify/php-event-logging/blob/main/docs/php-engineering-standards/STANDARDS_MANIFEST.md) lists the files, and only an adoption or upgrade may change them.
- **Pinned Operational Skills:** everything under `.agents/` and `.claude/`. The Manifest lists the files, and they follow the same rule.
- **`./llms.txt`:** entry point for AI consumers. It is not Markdown and is not a contract. It stays.
- **`./LICENSE`:** proprietary license. Its final text is a pending Owner decision.
