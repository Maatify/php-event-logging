# EL-DEC-004: Squash delivery to `main`

- **Decision ID:** EL-DEC-004
- **Status:** ACTIVE
- **Date:** 2026-12-24
- **Decision Authority:** Project Owner
- **Supersedes:** EL-DEC-003
- **Scope / Concern:** How the pre-RC work reaches `main`
- **Canonical Contract / Current Owner:** this record for the way of merging; the pinned GitHub Phase Stack Workflow for merge gates

## Context

[EL-DEC-003](EL-DEC-003-INCREMENTAL-INTEGRATION-INTO-MAIN.md) chose a merge commit for PR #23. Before the merge, the Owner stated that this project merges with squash, and PR #23 entered `main` that way as `b37f708de6edc493736c93672a4ea9ff0abc1d0b`.

## Decision

1. Every pull request to `main` is merged with squash, whatever its size.
2. The other parts of EL-DEC-003 stay in force: PR #23 was the first delivery and PR #6 needed no merge of its own. All remaining work reaches `main` in separate pull requests, one complete and reviewed Work Unit at a time.

## Rationale

One rule for every merge keeps the history of `main` uniform: one commit for each pull request. The commits and reviews of a Work Unit remain in its pull request.

## Consequences

- PR #23 is one commit in `main`. Its message lists the pull requests that it contains.
- The remaining steps of the [Blueprint](https://github.com/Maatify/php-event-logging/blob/74705965f1e98b6f069eea2cafdcb94e65e72c6f/docs/blueprints/PRE_RC_CONTRACT_SURFACE_CONSOLIDATION_BLUEPRINT.md), its Definition of Done and the release closure sequence stay mandatory.
- Every pull request to `main` needs the applicable gates on its exact head, a Lead review, and an explicit Owner instruction to merge.
- This decision does not authorize a merge, a tag, an RC or a release.
