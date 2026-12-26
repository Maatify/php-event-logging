# Pre-RC Release Closure Sequence

- **Status:** Active Release-Closure Program Definition
- **Package:** `maatify/php-event-logging`
- **Current lifecycle:** Development / Pre-Stable
- **Current active phase:** Phase D — Roadmap & Deferred-Commitment Closure

> This document defines the mandatory work before the first release. It exists so a future Lead session can continue the release-closure program without reconstructing the intended order from chat history.

---

## 1. Release-Closure Goal

Before the first RC/release action for `maatify/php-event-logging`, the package must reach a closed current-release scope:

- current Runtime/public surface intentionally consolidated;
- package-owned documentation reduced to current durable value;
- Engineering Standards adoption refreshed from the central standards repository using the canonical Adoption procedure;
- the resulting exact adopted standards set applied in a fresh full-library review;
- every confirmed standards finding remediated;
- every previously defined current-release roadmap commitment either completed or explicitly removed/reclassified by an Owner decision;
- no forgotten `Not Started`, `Pending`, partial, recommended-before-release, or silently deferred work remains in the current release scope;
- final verification is run against the exact final repository state.

The goal is not to preserve every historical suggestion. The goal is to prove that the package has **zero unresolved current-release commitments** before release authorization is considered.

---

## 2. Governing Principle

Git/PR history owns execution chronology. Active package documentation owns current truth, durable decisions, architecture, usage/integration, and explicitly approved future scope.

Each phase below must follow `AGENTS.md` and the pinned GitHub Phase Stack workflow:

`Blueprint → Work Units → Verification → Documentation Sweep → Final Review → Ready → Owner-controlled merge`

No later phase may be treated as implicitly complete because an earlier CI run or historical review passed.

---

## 3. Ordered Program

### Phase A — Pre-RC Contract & Documentation Consolidation

**Complete.** Every public contract was classified, the approved changes are in `main`, and every document that the package owns was reviewed. The Owner approved all recommendations of the classification on 2026-12-24. These permanent links show the evidence, and none of them is a current rule:

- the [Consolidation Blueprint](https://github.com/Maatify/php-event-logging/blob/74705965f1e98b6f069eea2cafdcb94e65e72c6f/docs/blueprints/PRE_RC_CONTRACT_SURFACE_CONSOLIDATION_BLUEPRINT.md), with the steps and the Definition of Done;
- the [Contract Classification Matrix](https://github.com/Maatify/php-event-logging/blob/b287fe25d318ce846bf4efd247abb71d6a651ebe/docs/blueprints/PRE_RC_CONTRACT_CLASSIFICATION_MATRIX.md), which used the legacy surface at commit `9f15eab7840940898e420bffde9e491e8d800139` as its baseline;
- the [retention matrix](https://github.com/Maatify/php-event-logging/blob/b287fe25d318ce846bf4efd247abb71d6a651ebe/docs/audits/DOCUMENTATION_INVENTORY.md) of the documents.

The result is described by the documents that own it, and [EL-DEC-005](../decisions/EL-DEC-005-STORED-AND-RETURNED-EVENTS.md), [EL-DEC-006](../decisions/EL-DEC-006-STORAGE-WRITER-CONTRACT.md) and [EL-DEC-007](../decisions/EL-DEC-007-EXTENSIBLE-CLASSES.md) record its decisions. The final review of `main` found defects. [PR #50](https://github.com/Maatify/php-event-logging/pull/50) and [PR #52](https://github.com/Maatify/php-event-logging/pull/52) fixed them, and [PR #51](https://github.com/Maatify/php-event-logging/pull/51) closed gaps in the tests.

This phase does **not** itself authorize release.

---

### Phase B — Engineering Standards Adoption Refresh

**Complete.** By Owner decision of 2026-12-23 this phase ran before the remaining Phase A work, so that Phase A is reviewed against the refreshed standards. [PR #25](https://github.com/Maatify/php-event-logging/pull/25) adopted upstream commit `00b71f00231aaaca820703f40e429093cfebee2c`, and PR #23 brought the result into `main`. [PR #49](https://github.com/Maatify/php-event-logging/pull/49) added the Operational Skills of the same commit. The [Manifest](https://github.com/Maatify/php-event-logging/blob/main/docs/php-engineering-standards/STANDARDS_MANIFEST.md) records the adopted Standards and Skills.

On 2026-12-25 the adopted commit was still the latest one in `Maatify-ltd/php-engineering-standards`. Phase F compares them again at the release state. A further upgrade runs only if a pinned file, the applicable set, or the Skills that apply to this package have changed. An upgrade follows `standards/STANDARDS_ADOPTION_STANDARD_AR.md`, read from the exact upstream commit that is to be adopted. That file is the only owner of the procedure.

---

### Phase C — Fresh Full-Library Standards Review & Remediation

**Complete.** A full review of the library ran against the pinned standards after Phases A and B. [PR #54](https://github.com/Maatify/php-event-logging/pull/54) fixed its findings. The three findings that needed an Owner decision, about `AGENTS.md`, the contact address and the license, are resolved as [EL-DEC-009](../decisions/EL-DEC-009-FIRST-RELEASE-SCOPE.md) decided.

A change that comes after this review follows the pinned standards in its own pull request. Phase F reviews the exact state that is to be released.

---

### Phase D — Roadmap & Deferred-Commitment Closure

**Open.** [EL-DEC-009](../decisions/EL-DEC-009-FIRST-RELEASE-SCOPE.md) records what the first release needs, and every item that it requires is implemented. Phases 0 to 5 of Admin Query are complete as well. The Owner accepted the failure reports after an independent review, and [issue #24](https://github.com/Maatify/php-event-logging/issues/24) holds the evidence.

[EL-DEC-017](../decisions/EL-DEC-017-NOTHING-MOVES-PAST-THE-FIRST-RELEASE.md) then added the work that EL-DEC-009 had moved to a later release. It is done in this order:

| Item | State |
|---|---|
| Outbox worker | Implemented, as [EL-DEC-018](../decisions/EL-DEC-018-OUTBOX-WORKER.md) decided |
| Reports for each domain | Implemented, as [EL-DEC-019](../decisions/EL-DEC-019-REPORTS.md) decided |
| Archiving and retention | AuditTrail and BehaviorTrace are implemented, as [EL-DEC-020](../decisions/EL-DEC-020-ARCHIVING-AND-RETENTION.md) decided. The other domains are not started |
| Delivery retries | Not started |
| Closure: test measurements, host integration documentation, check of the host repositories | Not started |

A commitment that appears later needs a classification by the Owner.

---

### Phase E — Current-Release Scope Closure Audit

**To be repeated after Phase D.** The audit was complete at commit `16a306e5b698a3c10da0344c12d5c1aaadb81fd2` on 2026-12-25, before EL-DEC-017 added more work. It searches the whole repository, with its issues and pull requests, for unfinished or postponed work, such as `TODO`, `Pending`, recommendations and open roadmap phases, and checks that the Package Reference covers every public class.

Phase F repeats this check on the exact state that is to be released.

#### Zero-open-commitment gate

Before final release readiness can pass:

- current-release required roadmap items = `0` incomplete;
- applicable standards findings = `0` unresolved;
- active current-release architectural decisions awaiting implementation = `0`;
- undocumented intentional public contracts = `0` known;
- obsolete historical Markdown retained without durable value = `0` known after the documentation rationalization gate;
- release-required verification gates not run/passing = `0`;
- ambiguous `Pending`/`Not Started` items without Owner disposition = `0`.

Explicit future-release scope may remain only when it is intentionally classified as future by Owner decision and does not masquerade as incomplete current-release work.

---

### Phase F — Final Release Readiness Certification

Only after Phases A–E are complete, perform the final exact-state release-readiness review.

Required checks include all applicable package gates at that future exact head, including:

- Composer validation and dependency/platform checks;
- security/audit gate;
- strict optimized PSR autoload validation;
- PHPStan/static analysis;
- Unit tests;
- Regression tests;
- strict real MySQL Integration on the supported PHP versions, with MySQL 8.0 and 8.4;
- Consumer Verification Harness;
- lowest-dependency verification;
- [Release Artifact Verification](../../TESTING_STRATEGY.md#release-artifact-verification), including the review by the Lead, as the pinned CI Workflow Standard §2.5 requires;
- examples validation where part of the current contract;
- workflow lint;
- whitespace/diff check;
- CI Gate;
- current documentation/runtime alignment;
- release presentation/version/license consistency;
- the description, website and topics of the GitHub repository, as the Library Presentation Standard §19 requires. They are empty today;
- final current-release commitment inventory with zero unresolved items.

All evidence must correspond to the exact release-candidate state. Historical green CI does not substitute for this gate.

Completion of Phase F means **release-ready**, not released. Tagging, RC publication, Stable publication, Packagist release handling, or GitHub Release creation still require explicit Owner authorization.

---

## 4. Git / Phase Sequencing

Work reaches `main` one reviewed Work Unit at a time, as [EL-DEC-004](../decisions/EL-DEC-004-SQUASH-DELIVERY-TO-MAIN.md) decides.

Do not put Standards Adoption Refresh, Standards Review/Remediation, remaining roadmap feature implementation, and final release certification into one giant implementation PR merely because they are consecutive gates.

A phase gets its own collecting branch only when its Work Units cannot enter `main` separately.

Recommended sequence from the live repository state at execution time:

1. Standards Adoption Refresh (Phase B), brought forward by Owner decision — complete;
2. Contract/Documentation Consolidation (Phase A) — complete;
3. Fresh Standards Review/Remediation (Phase C) — complete;
4. Roadmap/Deferred Commitment Closure (Phase D) — open;
5. Current-Release Scope Closure Audit (Phase E) — to be repeated after Phase D;
6. run Final Release Readiness Certification;
7. request Owner release authorization separately.

The merge of PR #23, or of any later Work Unit, into `main` does **not** satisfy Phase F and does not authorize an RC/Stable release. The later release-closure phases start from whatever exact live `main` state exists at that time.

The exact parent/base for each future phase must be resolved from live GitHub state at that time. Do not reuse the SHAs recorded in earlier phases.

---

## 5. Restart Instructions

A new Lead/chat session continuing the release-closure program must:

1. read `AGENTS.md`;
2. fetch latest exact `main` and open PR state;
3. read this `PRE_RC_RELEASE_CLOSURE_SEQUENCE.md` completely;
4. identify the last completed Phase from merged GitHub state, not chat memory;
5. if entering Standards Adoption Refresh, fetch the intended exact upstream `Maatify-ltd/php-engineering-standards` commit and read that commit's `standards/STANDARDS_ADOPTION_STANDARD_AR.md` before doing any adoption work;
6. if entering Standards Review, use only the freshly resolved local applicable Standards set;
7. read EL-DEC-009 and EL-DEC-017, and classify every commitment that appeared after it;
8. continue from the first incomplete mandatory gate.

---

## 6. Definition of Release-Closure Completion

The release-closure program is complete only when the repository can prove all of the following at one exact final state:

- current contract surface is intentional;
- current documentation is concise and authoritative;
- standards adoption is fresh and pinned;
- full-library compliance against that adoption is clean;
- all current-release roadmap commitments are complete or explicitly removed/moved by Owner decision;
- no previously planned current-release work is silently forgotten;
- all release-required tests/verification pass;
- no known current-release suggestion, recommendation, pending phase, or implementation gap remains open;
- package is ready for an Owner-controlled release decision.
