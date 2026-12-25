# Pre-RC Release Closure Sequence

- **Status:** Active Release-Closure Program Definition
- **Package:** `maatify/php-event-logging`
- **Current lifecycle:** Development / Pre-Stable
- **Current active phase:** Phase C — Fresh Full-Library Standards Review & Remediation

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

Before Phase C starts, compare the recorded Adoption Commit with the current state of `Maatify-ltd/php-engineering-standards`. Run a further upgrade only if a pinned file, the applicable set, or the Skills that apply to this package have changed. An upgrade follows `standards/STANDARDS_ADOPTION_STANDARD_AR.md`, read from the exact upstream commit that is to be adopted. That file is the only owner of the procedure.

---

### Phase C — Fresh Full-Library Standards Review & Remediation

**Owner decision (2026-12-24):** a full review ran against the refreshed standards before Phase A finished, and its findings were fixed in Phase A under [EL-DEC-001](../decisions/EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md). That review does not replace the fresh review below, which covers the final integrated state.

After Phases A and B are integrated, perform a **new full review of the then-current library** against the freshly adopted exact standards set.

Do not reuse the historical standards audit or the previous PR #6 acceptance as current compliance evidence.

#### Review basis

1. latest exact `main` / phase base state;
2. current `AGENTS.md`;
3. freshly generated `STANDARDS_MANIFEST.md`;
4. only the Profiles and Standards resolved as applicable by the refreshed Adoption set;
5. current Runtime, schema, Composer metadata, CI, tests, public docs, integration docs, examples, and release-facing presentation.

#### Required output

Produce an evidence-based findings matrix. Every applicable requirement must end as one of:

- compliant / proven;
- finding requiring remediation;
- not applicable, with reason from the Standard's applicability;
- explicit Owner-approved exception, if the governing Standard/process allows it.

A report alone is insufficient. Every confirmed finding in the current-release scope must be fixed through Work Units and reverified.

#### Exit condition

Phase C closes only when:

- the freshly adopted applicable Standards have been fully reviewed;
- all current-release findings are resolved;
- no known applicable standards violation remains;
- exact-head CI/verification evidence corresponds to the remediated state.

---

### Phase D — Roadmap & Deferred-Commitment Closure

After standards compliance is clean, perform a repository-wide commitment inventory before implementing remaining planned functionality.

The purpose is to prevent previously agreed work from being forgotten merely because its roadmap/document has become old.

#### Mandatory sources

Review at minimum:

- every file currently under `docs/roadmap/`;
- current `docs/architecture/DEFERRED_SCOPE.md`;
- active architecture/decision documents that contain `future`, `deferred`, `pending`, `not started`, partial, or prerequisite work;
- current Package Reference and CHANGELOG for promised/incomplete capabilities;
- active testing/examples plans containing pre-release requirements or recommendations;
- any current Blueprint/Owner decision that explicitly schedules later work.

The repository currently contains one roadmap, `docs/roadmap/ADMIN_QUERY_API_ROADMAP.md`.

This list is a snapshot only. A future session must enumerate the live repository again.

#### Known current roadmap state at this snapshot

`ADMIN_QUERY_API_ROADMAP.md` currently records:

- Phase 4 pagination: complete;
- Phase 5 Reporting and Dashboard Summary Contracts: **Not Started**;
- Phase 6 Host Integration Documentation and Validation: **Pending Phase 5**.

The testing and examples roadmap is retired. `TESTING_STRATEGY.md` owns its permanent rules, its gate before the first release, RC included, and the requirement about one-time codes and session secrets, which is still open. `docs/architecture/DEFERRED_SCOPE.md` lists its optional additions, which still need a classification below.

Do not assume that an old item is incomplete merely because a document still lists it, and do not assume that it is complete merely because similar work exists.

#### Commitment classification

Every live roadmap/deferred item must be classified with evidence as exactly one of:

- `COMPLETE — PROVEN IN CURRENT REPOSITORY`;
- `REQUIRED FOR CURRENT RELEASE — IMPLEMENT`;
- `OWNER-REMOVED FROM CURRENT RELEASE`;
- `OWNER-MOVED TO EXPLICIT FUTURE RELEASE`.

There is no fifth implicit `leave pending` state.

If an item is already implemented, prove it and retire/consolidate the completed roadmap history during documentation rationalization.

If an item remains required for the current release, execute it as its own Phase or Work Units.

If an item is intentionally not part of the current release, that must be an explicit Owner decision and the active documentation must clearly place it in future scope rather than leaving ambiguous `Pending`/`Not Started` language.

#### Admin Query roadmap requirement

Unless an explicit Owner decision changes the current-release scope, the currently unimplemented roadmap sequence must be addressed rather than forgotten:

1. Phase 5 — Reporting and Dashboard Summary Contracts for all six domains;
2. Phase 6 — Host Integration Documentation and Validation after Phase 5.

No domain may be silently omitted from the roadmap closure.

---

### Phase E — Current-Release Scope Closure Audit

After all required roadmap implementation phases are complete, run a final closure inventory over the entire repository.

This is not a historical audit artifact that must live forever. Its durable outcome should be represented in current authoritative docs and Git/PR history.

The Lead must search for unresolved current-release indicators including, as applicable:

- `Not Started`;
- `Pending`;
- `Partial`;
- `TODO` / `TBD`;
- `recommended before release` / `required before Stable`;
- deferred items without an explicit future-release Owner decision;
- active blueprints whose implementation is still incomplete;
- roadmaps with open current-release phases;
- current Package Reference gaps;
- examples/testing/security/CI requirements not yet proven.

Each hit must be dispositioned against the current release scope. Do not mechanically delete wording; resolve the underlying commitment first.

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
- strict real MySQL Integration on supported PHP versions;
- Consumer Verification Harness;
- lowest-dependency verification;
- Release Artifact Verification with a local command, as the pinned CI Workflow Standard §2.5 requires. The command does not exist yet;
- examples validation where part of the current contract;
- workflow lint;
- whitespace/diff check;
- CI Gate;
- current documentation/runtime alignment;
- release presentation/version/license consistency;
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
3. start a dedicated Fresh Standards Review/Remediation phase;
4. after compliance is clean, start the Roadmap/Deferred Commitment Closure program, split into real feature phases as required;
5. after all required roadmap work is complete, run the Current-Release Scope Closure Audit;
6. run Final Release Readiness Certification;
7. request Owner release authorization separately.

The merge of PR #23, or of any later Work Unit, into `main` does **not** satisfy Phases C–F and does not authorize an RC/Stable release. The later release-closure phases start from whatever exact live `main` state exists at that time.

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
7. if entering Roadmap Closure, enumerate the live `docs/roadmap/` directory and current deferred commitments again;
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
