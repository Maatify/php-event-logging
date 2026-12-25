# EL-DEC-003: Incremental integration into `main`

- **Decision ID:** EL-DEC-003
- **Status:** SUPERSEDED
- **Superseded By:** [EL-DEC-004](EL-DEC-004-SQUASH-DELIVERY-TO-MAIN.md)
- **Date:** 2026-12-24
- **Decision Authority:** Project Owner
- **Scope / Concern:** How the pre-RC work reaches `main`
- **Canonical Contract / Current Owner:** EL-DEC-004

## Context

The [Blueprint](https://github.com/Maatify/php-event-logging/blob/74705965f1e98b6f069eea2cafdcb94e65e72c6f/docs/blueprints/PRE_RC_CONTRACT_SURFACE_CONSOLIDATION_BLUEPRINT.md) collected the whole consolidation phase in PR #23, which was to be squash-merged into PR #6 and then into `main`. Seven reviewed Work Units later, PR #23 differs from `main` in 510 files, and more work was still planned for it.

The pinned GitHub Phase Stack Workflow does not require this. A collecting branch is optional (§1.2), and a pull request can target `main` directly when no separate collection is needed (§2.1).

## Decision

1. The scope of PR #23 is closed. It contains the Work Units merged into it up to PR #32 and the record of this decision. Only corrections from its final review may be added.
2. PR #23 targets `main` directly instead of PR #6. Its branch already contains every commit of PR #6, so PR #6 needs no merge of its own.
3. PR #23 enters `main` with a merge commit, so that each reviewed Work Unit remains a separate commit.
4. All remaining work reaches `main` in separate pull requests, one complete and reviewed Work Unit at a time.

## Rationale

A smaller pull request gets a better review, and finished work does not have to wait for unrelated work. The Work Units in PR #23 were already reviewed one by one, so its final review can concentrate on how they work together.

## Consequences

- `main` receives the finished Work Units before the phase is complete. Until then, it still contains duplicated architecture documents and contracts that may change under [EL-DEC-001](EL-DEC-001-PRE-RELEASE-CONTRACT-FREEDOM.md).
- The remaining steps of the Blueprint, its Definition of Done and the release closure sequence stay mandatory. Only the way the work is delivered changes.
- Every pull request to `main` needs the applicable gates on its exact head, a Lead review, and an explicit Owner instruction to merge.
- This decision does not authorize the merge of PR #23, a tag, an RC or a release.
