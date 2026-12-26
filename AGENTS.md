# Repository Agent Operating Contract

**Status:** Active operational instructions

This file activates the pinned engineering standards for this repository and adds the rules that only this project has. The standards own every general rule about evidence, scope, Git, pull requests, review, reports and documentation. This file does not repeat them.

---

## 1. Start of every task

1. Read this file, the [Standards Manifest](docs/php-engineering-standards/STANDARDS_MANIFEST.md) and the [decision index](docs/decisions/DECISIONS_INDEX.md). Together they name the sources that govern the task: the pinned standards, the Owner decisions that apply, and the documents in section 2.
2. Read the core role and authority rules, the applicability contracts, and every section that applies to the task from the local pinned files in their full meaning. A summary does not replace them.
3. Start every planning, execution, review or resumed task with the Skill `maatify-standards-context-lifecycle`. Then use the Skill for the current role and step:
   - planning and review by the Lead: `maatify-lead-engineering-review`;
   - execution: `maatify-engineering-execution`, with `maatify-impact-analysis` when the change has a material effect;
   - development of the package: `maatify-package-development`;
   - verification: `maatify-contract-verification`, `maatify-testing-verification` and `maatify-documentation-verification`, as the change requires;
   - Adoption, Upgrade or Manifest Validation: `maatify-standards-adoption-upgrade`;
   - a release: `maatify-release-publication`, and `maatify-strict-release-acceptance` for the Lead at an RC or Stable target.

The Skills are in `.agents/skills/`, with their Claude Code adapters in `.claude/skills/`. They lead to the pinned standards and own no rule.

A normal task follows Adoption Standard §10.1. Only an authorized Adoption, Upgrade or Manifest Validation follows §10.2 and §16.6. The pinned files that the Manifest lists, Skills and adapters included, are not edited locally.

`php .agents/helpers/maatify-governance-context.php` checks the local files against the Manifest.

This repository has no other `AGENTS.md` for a specific path.

---

## 2. Project sources

| Subject | Owner |
|---|---|
| Public contract of the package | [`EVENT_LOGGING_PACKAGE_REFERENCE.md`](EVENT_LOGGING_PACKAGE_REFERENCE.md), with the released tags and `CHANGELOG.md` |
| Owner decisions | [`docs/decisions/`](docs/decisions/DECISIONS_INDEX.md), and the Owner decisions inside the architecture documents |
| Approved design and limits of the domains | `docs/architecture/` |
| Gates and what the tests must prove | [`TESTING_STRATEGY.md`](TESTING_STRATEGY.md) |
| Order and state of the remaining work | `docs/roadmap/` and `docs/blueprints/` |
| List of the Markdown files that the package owns | [`docs/audits/DOCUMENTATION_INVENTORY.md`](docs/audits/DOCUMENTATION_INVENTORY.md) |
| How to use the package | The Usage Guide, the README and the examples, which follow the contract and do not create one |

- When the code contradicts the Package Reference, that is a defect. The code does not silently redefine the contract. A public PHP symbol is not a protected contract only because it exists.
- The decisions inside the architecture documents have the authority of an Owner decision.
- An approved decision for one domain overrides older general wording for that domain.
- A proposed design is not implemented Runtime. It needs explicit approval and its own Runtime task.
- A blueprint holds the complete contract that its implementation needs. Required rules are not left in comments or pull request descriptions.
- A lasting decision about architecture or compatibility is recorded, and the affected documents agree with it, before Runtime work starts.
- No Runtime work starts while active architecture documents contradict each other. The document that is wrong is corrected itself; a note in a pull request does not correct it.

For work on Admin Query, read the [architecture](docs/architecture/ADMIN_QUERY_API_ARCHITECTURE.md) and the [roadmap](docs/roadmap/ADMIN_QUERY_API_ROADMAP.md) as well.

---

## 3. Contract changes

`maatify/php-event-logging` has no versioned release yet. Until its first Stable release, [EL-DEC-008](docs/decisions/EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md) allows its contracts to change, those of an RC included, and `maatify/event-logging` `v1.0.0` is not a compatibility target.

From the first Stable release on, the Public Contract Evolution Standard protects the released contract in full. In this package, the contract covers these points in particular:

- query filters and their validation, limit normalization, and cursor activation and order;
- how a stored row becomes an event, and what happens when a stored value is corrupt;
- the serialized keys of every DTO and their order;
- the class, message prefix and previous exception of every exception, and the point where it is thrown;
- the behavior of the write policies;
- whether a domain fails open or closed;
- the schema and its indexes, where compatibility depends on them;
- the factories, the providers and the container definitions.

An internal change that claims to keep this behavior proves it with Regression and Integration tests.

---

## 4. Replacing an API

This rule applies to every API until the first Stable release. After it, the rule applies only to an API that no release contains and that is explicitly classified as superseded. The replacement is one change set:

1. Add the approved replacement, with Unit tests, and with Integration tests on real MySQL when it touches storage.
2. Keep the behavior that a Stable release protects, and prove it with Regression tests.
3. Delete the old code, its tests, and every reference that presents it as usable.
4. Update the documents that describe it, and `CHANGELOG.md`.

The old API does not stay, not even as deprecated, unless the Owner decides so. Its existing tests do not protect it. From the first Stable release on, the maintained host repositories are also searched, and every use that is found is moved. Such a use does not turn the old API into a protected contract, and it does not delay the deletion unless the Owner decides so.

---

## 5. Documents

- When a Markdown file that the package owns is added, removed or materially changed, the [Documentation Inventory](docs/audits/DOCUMENTATION_INVENTORY.md) is updated in the same pull request. A new document is also linked from the document that leads to its subject.
- Before a document is deleted, the whole file is read. It is deleted only when every rule, decision, future commitment and unique fact in it has another owner. Otherwise that content moves first, without a change of its meaning.

---

## 6. Reports and merging

A report says for each check whether it passed, failed, was skipped, was not run, was reported by another environment, or could not run because something was missing.

[EL-DEC-004](docs/decisions/EL-DEC-004-SQUASH-DELIVERY-TO-MAIN.md) requires a squash merge. The merge command names the expected head commit, so that a pull request that has moved in the meantime is not merged by accident.
