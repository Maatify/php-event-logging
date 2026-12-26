# EL-DEC-017: Nothing moves past the first release

- **Decision ID:** EL-DEC-017
- **Status:** ACTIVE
- **Date:** 2026-12-26
- **Decision Authority:** Project Owner
- **Supersedes:** in [EL-DEC-009](EL-DEC-009-FIRST-RELEASE-SCOPE.md), the section "Moved to a later release" except item 3, and the two consequences that follow from it
- **Scope / Concern:** What happens to the work that EL-DEC-009 moved to a later release
- **Canonical Contract / Current Owner:** this record for the scope; the [release closure sequence](../blueprints/PRE_RC_RELEASE_CLOSURE_SEQUENCE.md) for the progress

## Context

[EL-DEC-009](EL-DEC-009-FIRST-RELEASE-SCOPE.md) moved several capabilities to a later release that was never planned. The Owner decided to postpone nothing.

## Decision

1. The first release, RC included, contains all of these. The work is done in this order:
   1. the outbox worker for AuthoritativeAudit;
   2. reports for each domain, such as counts, trends and summaries;
   3. archiving to MySQL, reading from the archive, and retention. The host sets the period and runs the job;
   4. delivery retries: the package computes the next attempt, and finds the deliveries that are due and those that failed permanently. The host sends;
   5. closure: coverage and mutation testing in CI, the documentation for host integration, and a check of the maintained host repositories.
2. Separate packages for the domains are dropped. The domains stay isolated inside this one package.

This replaces the section "Moved to a later release" of EL-DEC-009, except item 3, which EL-DEC-013 had already replaced. It also replaces the consequences there that the first release has no reports and does not copy AuthoritativeAudit events, and that a moved item needs a separate approval. The required items of EL-DEC-009 stay in force.

## Rationale

- Until the first Stable release, [EL-DEC-008](EL-DEC-008-PRE-STABLE-CONTRACT-FREEDOM.md) allows every contract and table to change. The remaining work affects both, so it is cheaper before the release than after it.
- One package per domain would add releases and dependencies, and no host needs one.

## Consequences

- The design of each item needs the approval of the Owner before its implementation starts, and each item has its own pull requests.
- Screens, permissions, exports and sending stay with the host.
- The release closure sequence is open again from Phase D.
- This decision does not authorize a merge, a tag, an RC or a release.
