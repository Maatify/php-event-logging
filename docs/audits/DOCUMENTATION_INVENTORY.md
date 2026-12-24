# Documentation Inventory

This document lists every Markdown file that the package owns, what it is for, and whether it stays. It is the deliverable of Step 10 of the [Consolidation Blueprint](../blueprints/PRE_RC_CONTRACT_SURFACE_CONSOLIDATION_BLUEPRINT.md#step-10--repository-wide-markdown-documentation-rationalization-review). Every file was read in full at `main` commit `1ff0f0bf02a8108bd73512fb72de256207e96bb9`.

The classes are those of the Blueprint:

- **KEEP — CURRENT:** needed to understand, use, operate, test, secure or maintain the package.
- **KEEP — FUTURE:** holds approved work that is not implemented and has no other home.
- **CONSOLIDATE:** holds lasting content that must move to another document before the file is deleted.
- **DELETE — HISTORY:** holds only completed work, or content that is recorded elsewhere.

A disposition does not carry itself out. Step 11 makes the changes in the last column. No file is deleted because a date or a release has passed. Each deletion needs both of these, in the same pull request:

- a check of the whole file, as `AGENTS.md` §2.7 requires, which shows that every rule, decision and commitment that still applies has another owner;
- the correction of every reference to the file in the documents that remain.

## Files that stay

| Path | Class | What it owns | Change in Step 11 |
|---|---|---|---|
| `./README.md` | KEEP — CURRENT | Overview and entry point | None |
| `./EVENT_LOGGING_PACKAGE_REFERENCE.md` | KEEP — CURRENT | The public contract | None |
| `./docs/guides/USAGE_GUIDE.md` | KEEP — CURRENT | How to use the package | None |
| `./schema/README.md` | KEEP — CURRENT | Index of the SQL files and tables | None |
| `./CHANGELOG.md` | KEEP — CURRENT | Changes that affect a consumer, and what to do about them | Remove entries that only describe internal document changes |
| `./SECURITY.md` | KEEP — CURRENT | How to report a vulnerability | None. The contact address is a pending Owner decision |
| `./CONTRIBUTING.md` | KEEP — CURRENT | How to contribute, and the rules for examples | Its architectural rules repeat the logging architecture and the Package Reference: replace them with links. The contact address is the same pending decision |
| `./CODE_OF_CONDUCT.md` | KEEP — CURRENT | Community conduct | None. The contact address is the same pending decision |
| `./AGENTS.md` | KEEP — CURRENT | Rules for review and execution | None. Its rules about audits also apply to later ones |
| `./TESTING_STRATEGY.md` | KEEP — CURRENT | Gates, what the tests must prove, and the open requirement about one-time codes and session secrets, which Phase D must classify before the first release | None |
| `./docs/architecture/LOGGING_ARCHITECTURE.md` | KEEP — CURRENT | Responsibilities, construction, isolation, and where a failure stops. It records that [issue #24](https://github.com/Maatify/php-event-logging/issues/24), the safe content of failure reports, must be settled before the first release | None |
| `./docs/architecture/LOGGING_DOMAIN_RULES.md` | KEEP — CURRENT | How to choose a domain, and what an event may contain | None |
| `./docs/architecture/AUTHORITATIVE_AUDIT_PIPELINE.md` | KEEP — CURRENT | The outbox and the log, and the requirements for a worker | None |
| `./docs/architecture/STORAGE_AND_SCHEMA.md` | KEEP — CURRENT | Design rules for storage | None. The minimum MySQL version is a pending decision |
| `./docs/architecture/PRIMITIVE_READ_QUERY_SUPPORT_DESIGN.md` | KEEP — CURRENT | Design of cursor reads | Receives one fact from the classification matrix, see below |
| `./docs/architecture/ADMIN_QUERY_API_ARCHITECTURE.md` | KEEP — CURRENT | Design of Admin Query and its Owner decisions | Receives one fact from the classification matrix, see below |
| `./docs/decisions/DECISIONS_INDEX.md` | KEEP — CURRENT | Index of the Decision Records | Name an owner that remains after the Blueprint is deleted |
| `./docs/decisions/EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md` | KEEP — CURRENT | Contracts may change until the first release | None |
| `./docs/decisions/EL-DEC-002-MULTI-CAPABILITY-SOURCE-TOPOLOGY.md` | KEEP — CURRENT | Layout of `src/` | None |
| `./docs/decisions/EL-DEC-003-INCREMENTAL-INTEGRATION-INTO-MAIN.md` | KEEP — CURRENT | Superseded decision about delivery. A Decision Record stays when it is superseded, and EL-DEC-004 keeps parts of it in force | Same as the index |
| `./docs/decisions/EL-DEC-004-SQUASH-DELIVERY-TO-MAIN.md` | KEEP — CURRENT | Squash merges and separate pull requests | Same as the index |
| `./docs/decisions/EL-DEC-005-STORED-AND-RETURNED-EVENTS.md` | KEEP — CURRENT | Event types and reading in BehaviorTrace and DiagnosticsTelemetry | Its header says that the change is not implemented yet: correct it |
| `./docs/decisions/EL-DEC-006-STORAGE-WRITER-CONTRACT.md` | KEEP — CURRENT | Name and construction of the storage writers | Same correction |
| `./docs/decisions/EL-DEC-007-EXTENSIBLE-CLASSES.md` | KEEP — CURRENT | Which classes a host can extend | Same correction |
| `./docs/audits/DOCUMENTATION_INVENTORY.md` | KEEP — CURRENT | This list, which `AGENTS.md` §2.7 requires | Reduce it to the documents that remain |
| `./docs/architecture/DEFERRED_SCOPE.md` | KEEP — FUTURE | Capabilities that may come later, and what always belongs to the host | None |
| `./docs/roadmap/ADMIN_QUERY_API_ROADMAP.md` | KEEP — FUTURE | Phases 5 and 6 of Admin Query. Neither is implemented | None. Phase D of the closure sequence decides both |
| `./docs/blueprints/PRE_RC_RELEASE_CLOSURE_SEQUENCE.md` | KEEP — FUTURE | The mandatory work between this phase and the first release | Shorten the record of Phase B, which is complete. Its [retirement](#release-closure-sequence) is assessed when the release closure is finished |

## Files that go away or are assessed later

| Path | Class | When |
|---|---|---|
| `./docs/audits/ADMIN_QUERY_PHASE_1_RUNTIME_COMPATIBILITY_INVENTORY.md` | DELETE — HISTORY | Step 11 |
| `./docs/blueprints/PRE_RC_CONTRACT_CLASSIFICATION_MATRIX.md` | CONSOLIDATE | Step 11, after the two facts below have moved |
| `./docs/blueprints/PRE_RC_CONTRACT_SURFACE_CONSOLIDATION_BLUEPRINT.md` | DELETE — HISTORY | When the phase closes, after the same check. Until then it is the active plan |

### Phase 1 compatibility inventory

It was kept because the contract classification depended on it. The Owner approved the classification, and every change is in `main`, so that reason is gone.

| Content | Where it is recorded |
|---|---|
| Tables, columns and 38 index names | `schema/*.sql`, which still has every index that the file names |
| Signatures of the cursor queries and their DTOs | `src/`, where every parameter it lists still exists, and the [Package Reference](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#8-cursor-reads). The legacy code is in Git at `9f15eab7840940898e420bffde9e491e8d800139` |
| Cost of an ID filter without its type filter | [Admin Query architecture](../architecture/ADMIN_QUERY_API_ARCHITECTURE.md#id-filters-without-a-type-filter) |
| Agreement between counts and events, one row mapper, translation of exceptions, result type | [Admin Query architecture](../architecture/ADMIN_QUERY_API_ARCHITECTURE.md#design-rules) |
| The removed pagination wrapper | [Admin Query architecture](../architecture/ADMIN_QUERY_API_ARCHITECTURE.md#the-earlier-pagination-wrapper-stays-removed) |
| API of `maatify/persistence` `v1.1.0` | Obsolete. The package now uses `maatify/php-persistence`, which owns its own contract |
| Choice of the first domain, conditions for Phase 2, verdict | Completed work, recorded in Git |

The Consolidation Blueprint names this file as its baseline in sections 2, 7 and 12. Step 11 changes those passages when it deletes the file.

### Contract classification matrix

It sets its own condition for retirement: every change must have reached the Package Reference, the architecture and `CHANGELOG.md`. All four changes have. The [Decision Records](../decisions/DECISIONS_INDEX.md) hold the decisions, their reasons and the rejected alternatives, and [`public-contract.txt`](../../tests/Fixtures/public-contract.txt) protects the result.

Two facts are recorded only there and must move first:

1. **To the cursor read design:** adding `read()` to another domain adds a method to a public interface. Callers are not affected, but a host that implements the interface is, so it is cheaper before the first release.
2. **To the Admin Query architecture:** an invalid Admin Query request has its own exception, separate from the one for commands and cursor queries, so that a host can answer a wrong filter without also catching recording errors.

The Consolidation Blueprint stays active after the matrix is deleted, and it refers to the matrix twice. Step 11 corrects both passages in the same change:

- **Step 1, "Deliverable":** state that the classification is complete, and link the matrix at a fixed commit in Git instead of the file.
- **Step 7, "Result":** keep the links to EL-DEC-005, EL-DEC-006 and EL-DEC-007. Replace the link to "How the changes are delivered" with the statement that all four changes are in `main`, and link their pull requests.

### Consolidation Blueprint

It governs Steps 11 to 15 and is still needed. The [closure sequence](../blueprints/PRE_RC_RELEASE_CLOSURE_SEQUENCE.md) owns the work after it, the Decision Records own its decisions, and its lasting constraints are rules of the architecture documents. The roadmap, the closure sequence, the decision index, EL-DEC-003 and EL-DEC-004 refer to it, and those references must be corrected when it is deleted.

### Release closure sequence

It stays, and publishing a release does not retire it. When the release closure is finished, its retirement is assessed. It can be deleted only after its lasting rules, decisions and remaining commitments have another owner. These documents depend on it today:

- the [testing strategy](../../TESTING_STRATEGY.md#before-the-first-release) leaves the full list of the release gate to it, and the classification of the open requirement about secrets to its Phase D;
- [Storage and schema](../architecture/STORAGE_AND_SCHEMA.md#database) leaves the decision about the minimum MySQL version to its Phase D;
- the [Admin Query roadmap](../roadmap/ADMIN_QUERY_API_ROADMAP.md) takes from it the rule that Phases 5 and 6 come before the first release, unless the Owner decides otherwise;
- the Consolidation Blueprint, EL-DEC-003 and EL-DEC-004 name it as mandatory.

## Pending decisions named here

The contact address, the text of the license and the minimum MySQL version are pending decisions that affect the wording of documents. They are not the complete list of what is open before the first release. Issue #24 and the requirement about one-time codes and session secrets are separate security conditions, and Phase D of the closure sequence takes the full inventory. This review settles none of them.

## Outside this review

- **Pinned engineering standards:** everything under `docs/php-engineering-standards/`. The [Manifest](../php-engineering-standards/STANDARDS_MANIFEST.md) lists the files, and only an adoption or upgrade may change them.
- **`./llms.txt`:** entry point for AI consumers. It is not Markdown and is not a contract. It stays.
- **`./LICENSE`:** proprietary license. Its final text is a pending Owner decision.
