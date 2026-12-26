# EL-DEC-009: Scope of the first release

- **Decision ID:** EL-DEC-009
- **Status:** ACTIVE
- **Date:** 2026-12-25
- **Decision Authority:** Project Owner
- **Superseded By:** in part. [EL-DEC-011](EL-DEC-011-REASON-OF-A-REJECTED-EVENT.md) makes an exception to required item 1. [EL-DEC-013](EL-DEC-013-READ-IN-ALL-DOMAINS.md) replaces later item 3, and [EL-DEC-017](EL-DEC-017-NOTHING-MOVES-PAST-THE-FIRST-RELEASE.md) replaces the rest of the section about a later release and the second and third consequence
- **Scope / Concern:** What must be finished before the first release, RC included, and what moves to a later one
- **Canonical Contract / Current Owner:** this record for the scope; the [release closure sequence](../blueprints/PRE_RC_RELEASE_CLOSURE_SEQUENCE.md) for the progress

## Context

Phase D of the release closure sequence requires that every open commitment is either finished before the first release or moved out of it by the Owner. An inventory of the roadmap, the deferred scope, the active documents and the open issues found the items below. The Owner approved the proposal for all of them.

## Decision

### Required before the first release

1. **Failure reports.** The report of a fail-open recorder to the PSR-3 logger contains the class and code of the exception and the SQLSTATE, and never the message of the exception. This is the direction for [issue #24](https://github.com/Maatify/php-event-logging/issues/24).
2. **One-time codes and session secrets.** The five fail-open domains mask such values, and AuthoritativeAudit rejects a payload that contains them. The Package Reference lists the [names that count](../../EVENT_LOGGING_PACKAGE_REFERENCE.md#names-of-one-time-codes-and-session-secrets).
3. **MySQL versions.** The minimum is MySQL 8.0. CI also tests 8.4.
4. **Contact address.** It becomes `support@maatify.dev`, as the Documentation Lifecycle Standard §7 requires, after the Owner has confirmed that the mailbox works.
5. **License.** The package gets the license text of the published Maatify libraries, as in [`maatify/php-persistence` `v1.2.0`](https://github.com/Maatify-ltd/php-persistence/blob/v1.2.0/LICENSE). It is a proprietary license: written authorization from Maatify Ltd. is required before use, and Maatify Ltd. issues that license at no charge. The license section of the README follows the same libraries. The Owner approves the text before it is merged.
6. **`AGENTS.md`.** General rules that the pinned standards already own are removed from it, as the AI Collaboration Workflow §1.2 requires.

### Moved to a later release

1. Phases 5 and 6 of the [Admin Query roadmap](../roadmap/ADMIN_QUERY_API_ROADMAP.md): reports, dashboard summaries, and the host integration work that follows them.
2. The capabilities in [Deferred scope](../architecture/DEFERRED_SCOPE.md): the outbox worker, archiving, delivery retries, the further test measurements and separate packages. Retention stays with the host.
3. `read()` in the four domains that do not have it. Whether they get it is decided before the first Stable release, because adding it later would break hosts that implement the reading interface.

No later release is planned for these items yet.

## Rationale

The required items affect security, legal terms, or what a host can rely on. The moved items add capabilities, and the package is complete and correct without them.

## Consequences

- Each required item gets its own pull request, with tests when it changes code. The contact address and the license may share one.
- The first release has no reports, and does not copy AuthoritativeAudit events from the outbox to the log. The documentation must keep saying so.
- A moved item still needs a separate Owner approval before work on it starts.
- This decision does not authorize a merge, a tag, an RC or a release.
