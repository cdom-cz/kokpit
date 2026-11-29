---
phase: 23-client-sharing-and-ai-export
plan: 02
subsystem: testing
tags: [partner-audit, canary, route-walk, channel-matrix, translations, knowledge]
requires:
  - phase: 23-01
    provides: client-bound Partner scope, policies and the 404 of the image route (wave 1 sibling; the assertions below hold once both are merged)
provides:
  - Partner audit declaration of KnowledgeArticle and KnowledgeArticleImage as Partner-visible, with share and export record abilities
  - shared general canary article per client (one Partner-visible article and image per client)
  - route walk expectations of the image route under the new seam
  - foreign channel cells for the article UI, the image UI and the image downloads
  - Czech copy of the whole phase (knowledge.sharing, knowledge.export, knowledge.partner)
affects: [23-03, 23-04, 23-05, 23-06, 23-07, 23-08, 23-09, 23-10]
tech-stack:
  added: []
  patterns: [audit declarations land with the seam they prove (D-19)]
key-files:
  created: []
  modified:
    - tests/Support/PartnerMatrix.php
    - tests/Audit/PartnerActionsTest.php
    - tests/Support/CanaryRegistry.php
    - tests/Isolation/RouteWalkTest.php
    - tests/Support/ChannelMatrix.php
    - tests/Support/ChannelProbe.php
    - lang/cs/knowledge.php
key-decisions:
  - "share and export are record abilities declared false for a Partner in every state (PD-23-6)"
  - "the whole phase copy is written once here, with no kind-change row (PD-23-1, PD-23-9)"
requirements-completed: [SHARE-01, SHARE-02, SHARE-04, SEC-04, AI-02]
duration: 25min
completed: 2026-11-29
status: complete
commits: 3
plan_head_before: 1c7e2f52fbea96bc967fe7141b8d83df94e69a57
plan_head_after: 90665047f7f5efb8af0629ccd36707790594554c
actuals:
  tokens: 14000
  tasks: 3
  commits: 3
---

# Phase 23 Plan 02: Partner audit harness and Czech copy Summary

**Partner audit, canary registry, route walk and channel matrix now treat the shared knowledge article and its image as Partner-visible (own shared row only, never share or export), and the Czech copy of the whole phase exists once in lang/cs/knowledge.php.**

## Performance

- Duration: about 25 minutes
- Tasks: 3 of 3
- Files modified: 7 (no file created)
- Commits (code): 3, plus this SUMMARY commit

## Accomplishments

- `PartnerMatrix`: `RECORD_ABILITIES` gained `share` and `export`; `KnowledgeArticle` and `KnowledgeArticleImage` moved from the Admin-only list into `partnerAbilities()` after `CashReceipt` (class `viewAny` true, `create` false; `view` true only in `own_visible`; `update`, `delete`, and for the article `share` and `export` false in every state). The two reasons that promised sharing "in Phase 23" were reworded (PD-23-15).
- `PartnerActionsTest::auditActionsScene()` builds `own_visible` (general canary of client A, and its image), `own_hidden` (an unshared general article of client A and an image of it without a stored object) and `foreign` (canary of client B and its image) for both models; the Admin dataset runs over the new rows unchanged.
- `CanaryRegistry`: the general canary article of each client is written with `client_visible => true`; incident hub, sub-page and retrospective stay unshared. `CanaryRegistryTest` needed no edit (its exact-one-row case now finds one own row per model; confirmed against the code).
- `RouteWalkTest`: the image test was replaced by two: Partner A gets 200 (`image/png`, `nosniff`) for the own shared canary image (one-byte object put at `storagePath()`) and 404 for client B's with no trace of client B in the body; a Partner without a client gets 403 for both. The `walkedKnowledgeImage()` docblock was reworded to the scoped-lookup rule.
- `ChannelMatrix`: article `ui`, image `ui` and image `downloads` are now `FOREIGN`; the two comment rows were reworded; the `ChannelProbe` comment at the attachment parameter was reworded (no logic change).
- `lang/cs/knowledge.php`: groups `sharing` (23 keys), `export` (10 keys) and `partner` (navigation, labels, columns, filter, meta, empty, empty_filtered, load_failed), exactly as listed in R-23-02-6; no existing group edited and no kind-change row.

## Task Commits

1. Task 1 (tracer): `722605ad` - test(knowledge): declare shared articles in the partner audit
2. Task 2: `3dd8f5a8` - test(knowledge): expect the shared image served and client B's refused
3. Task 3: `9066504` - feat(knowledge): add Czech copy for sharing, AI export and partner screens

## Deviations from Plan

### Auto-fixed Issues

None for correctness. One organisational deviation:

**1. [Scope grouping] Image ability and scene declarations committed with Task 1**
- **Found during:** Task 1
- **Issue:** Task 2 step 1 (image abilities in `PartnerMatrix`, image states in the scene) edits the same two files as Task 1. Moving only the article out of the Admin-only list would have left the image half-declared in an intermediate commit, and the two models share one canary fixture comment and scene block.
- **Fix:** Both models were declared in the Task 1 commit (`722605ad`); Task 2's commit holds the route walk, channel matrix and probe changes.
- **Files modified:** tests/Support/PartnerMatrix.php, tests/Audit/PartnerActionsTest.php
- **Commit:** 722605ad

## Verification

Worktree checks only, as required (no migrations, no DB tests):

- `php -l` clean on all 7 touched files.
- Acceptance greps: `'share', 'export'` 1; `KnowledgeArticle::class => [` in PartnerMatrix 1; `KnowledgeArticleImage::class => [` in PartnerMatrix 1; `sharing arrives in Phase 23` 0; `'client_visible' => true` in CanaryRegistry 2; `with a 403 and no trace of either` 0; `KnowledgeArticle::class => ['ui' => self::FOREIGN` 1; `KnowledgeArticleImage::class => ['ui' => self::FOREIGN` 1; `A Partner is refused before any lookup` 0; `'sharing' => [`, `'export' => [`, `'partner' => [` 1 each; `Změna druhu článku` 0.
- `php -r` groups-present check passes.
- `scripts/check-sensitive.sh` clean on every touched file; lefthook (sensitive-content, gitleaks) passed on all commits.
- Not run (post-merge of wave 1, in DDEV, one process at a time): `pest tests/Audit/PartnerActionsTest.php tests/Isolation/CanaryRegistryTest.php tests/Isolation/RouteWalkTest.php tests/Audit/ChannelMatrixTest.php tests/Feature/Knowledge/KnowledgeLangTest.php`, then `--testsuite=Audit`. Pint is not installed in the worktree (`vendor/bin/pint` absent); formatting follows the surrounding code.

## Dependencies on the wave 1 sibling (23-01)

The new assertions hold only once 23-01 is merged: the client-bound article and image scope and the `KnowledgeArticlePolicy` / `KnowledgeArticleImagePolicy` (view only through the scope, `share` and `export` false), the 404 of the image route for a Partner, and a 403 of the image route for a Partner without a client (`RouteWalkTest` expects it; if 23-01's controller keeps `viewAny` true for a client-less Partner, that case would answer 404 instead and the test row should be adjusted at merge).

## Known Stubs

None.

## Threat Flags

None. The plan only adds audit declarations, fixtures, tests and copy; T-23-06, T-23-07 and T-23-08 are mitigated as planned (real own_hidden and foreign rows, foreign channel cells, no internal vocabulary in the `partner` group).

## Self-Check: PASSED

- All 7 modified files exist; commits `722605ad`, `3dd8f5a8` and `9066504` are ancestors of HEAD.
