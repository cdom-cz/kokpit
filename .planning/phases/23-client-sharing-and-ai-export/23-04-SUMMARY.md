---
phase: 23-client-sharing-and-ai-export
plan: 04
subsystem: knowledge-sharing
tags: [laravel, eloquent-hook, filament, notifications, arch-test, pest]

requires:
  - phase: 23-01
    provides: the client_visible column, its two CHECK constraints and the Partner scope
  - phase: 23-02
    provides: the Czech copy under knowledge.sharing.withdrawn_*
  - phase: 23-03
    provides: ShareArticle and StopSharingArticle, the reviewed writers named by the Arch rule
provides:
  - "KnowledgeArticle saving hook: a stored shared row that becomes sensitive or whose client_id changes stops being shared in the same write"
  - "SharingWithdrawal enum (Sensitive, ClientChanged) with the Czech reason line"
  - "SaveResult::$withdrawn and SaveArticle::withdrawalOf(): what a save withdrew, for the screens"
  - "SharingWithdrawalNotification: the one persistent warning, used by the edit screen and the version restore modal"
  - "Arch rule: client_visible of an article is written only by ShareArticle, StopSharingArticle and the model"
affects: [23-06, 23-07, 23-08]

actuals:
  tokens: 14000
  tasks: 2
  commits: 2
plan_head_before: 818e6d942f818ec04f1e3881904aa93496288481
plan_head_after: b06a277a89e96dbc4f80082bf530447e015c38db

tech-stack:
  added: []
  patterns:
    - "the model enforces, the Action reports, the screen tells (PD-23-14): the hook flips the flag before the UPDATE, SaveArticle derives the reason from the locked row, the Filament call sites send the notification"
    - "a reviewed-writer Arch rule keyed on the model name: only files that name KnowledgeArticle are held to the writer list, so the project column of the same name stays outside it"

key-files:
  created:
    - app/Domain/Knowledge/Actions/SharingWithdrawal.php
    - app/Filament/Support/SharingWithdrawalNotification.php
    - tests/Feature/Knowledge/SharingWithdrawalTest.php
  modified:
    - app/Domain/Knowledge/Models/KnowledgeArticle.php
    - app/Domain/Knowledge/Actions/SaveResult.php
    - app/Domain/Knowledge/Actions/SaveArticle.php
    - app/Domain/Knowledge/Actions/RestoreVersion.php
    - app/Filament/Resources/KnowledgeArticleResource/Pages/EditKnowledgeArticle.php
    - app/Filament/Resources/KnowledgeArticleResource/Concerns/ManagesVersionActions.php
    - tests/Arch/KnowledgeSeamTest.php

key-decisions:
  - "No new decision: R-23-04-1 to R-23-04-8 were applied as written; the deviations below concern a result that was being dropped and a Pint rewrite"

requirements-completed: [SHARE-01, SEC-04]

status: complete
completed: 2026-11-29
commits: 2
---

# Phase 23 Plan 04: Automatic withdrawal of sharing Summary

**A `saving` hook on `KnowledgeArticle` ends the sharing in the same UPDATE when a shared article becomes sensitive or loses or changes its client; `SaveArticle` reports the reason, and the edit screen and the version restore modal show one persistent warning.**

## Accomplishments

- The hook (`KnowledgeArticle::booted()`) returns at once for a new row or a row whose stored `client_visible` is false. Otherwise it sets `client_visible` to false when `sensitive` is true or `client_id` is dirty. The flag changes before the UPDATE, so the two CHECK constraints stay the backstop and are never the error path, and the activity row of the save logs `client_visible` next to the change that caused it. It covers every writer of an existing row: the four write branches of `SaveArticle::update()`, the incident entry Actions that set `sensitive`, fixtures and future code. A row written shared in one insert stays shared. No kind branch (PD-23-1).
- `SharingWithdrawal` (`Sensitive`, `ClientChanged`) carries the Czech reason line. `SaveResult` gains `?SharingWithdrawal $withdrawn = null`, so every existing call stays valid. `SaveArticle::update()` remembers `$wasShared` after the locked read, and every `SaveResult` of the four branches carries `withdrawalOf($wasShared, $locked)`: null unless the row was shared and no longer is, `Sensitive` before `ClientChanged`.
- `SharingWithdrawalNotification::send()` sends a persistent warning titled "Sdílení článku bylo ukončeno" with exactly one reason line, naming neither the client nor the title. It is called by `EditKnowledgeArticle::handleRecordUpdate()` and by the success path of `ManagesVersionActions::runRestore()`.
- `KnowledgeSeamTest` has `KNOWLEDGE_SEAM_SHARE_WRITERS`, `knowledgeSeamNamesArticle()` and a rule that every app file naming `KnowledgeArticle` and writing `client_visible` is one of the three reviewed writers, each of which must still write it. A self-test covers a planted knowledge writer (reported), a planted project writer, the boolean cast, a comment and a `KnowledgeArticleResource` name (all ignored).
- `SharingWithdrawalTest` has 13 tests: sensitive toggle on the edit screen, no warning for an unrelated save, client removal, move to another client (the Partner of the new client sees nothing), project/folder/tag changes, new body (D-06, the Partner reads it), acknowledged ambiguous finding, reason order, unshared and unchanged saves, writers outside `SaveArticle`, the client reason on the edit screen, and the restore modal.

## Task Commits

1. Task 1 (tracer): `1d257530` feat(knowledge): withdraw sharing when a shared article becomes sensitive
2. Task 2: `b06a277a` feat(knowledge): cover every withdrawal cause and review the share flag writers

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 1 - Bug] RestoreVersion dropped the withdrawal from its result**
- **Found during:** Task 2
- **Issue:** `RestoreVersion::handle()` rebuilds the `SaveResult` after `$article->refresh()` with three arguments, so the restore modal would always read `withdrawn` as null and never show the warning (R-23-04-6 needs the result of `RestoreVersion::handle()` to carry it). The file is not in the plan's `files_modified`.
- **Fix:** it passes `$result->withdrawn` as the fourth argument.
- **Files modified:** `app/Domain/Knowledge/Actions/RestoreVersion.php`
- **Commit:** `b06a277a`

**2. [Style rule] The hook is registered with `self::saving(` instead of `static::saving(`**
- **Found during:** Task 1
- **Issue:** the plan's grep and R-23-04-1 name `static::saving(`; the project's Pint config (`self_static_accessor`) rewrites it to `self::saving(` in a final class, and CI runs Pint.
- **Fix:** kept the Pint form. The behavior is the same. The acceptance grep `grep -cF "static::saving("` prints 0 and `grep -cF "self::saving("` prints 1.
- **Files modified:** `app/Domain/Knowledge/Models/KnowledgeArticle.php`
- **Commit:** `1d257530`

**Total deviations:** 2 auto-fixed, no scope change.

## Verification

- Worktree: `php -l` clean on every touched file, Pint `--test` passed on the touched directories and test files, `scripts/check-sensitive.sh` clean, lefthook hook (sensitive-content, gitleaks) passed on both commits.
- A standalone run of the Arch helpers against the real tree finds `client_visible` writes in exactly `KnowledgeArticle.php` (names the model), `ShareArticle.php` and `StopSharingArticle.php` (name the model, reviewed) and in `CreateProject.php` and `ProjectResource.php` (do not name the model, ignored).
- Not run, by the worktree rule: Pest (needs the shared DB) and PHPStan (the worktree has no `vendor`). Both run after the wave merge in DDEV, one process at a time, never `--parallel`. The planned post-merge command for the plan is the one in `23-04-PLAN.md` `<verification>`.

## Known Stubs

None.

## Threat Flags

None. T-23-13, T-23-14 and T-23-15 are mitigated as planned (hook on every write of an existing shared row, reviewed-writer rule with a self-test, flag flipped before the UPDATE so no CHECK violation reaches the user).

## Self-Check: PASSED

- FOUND: app/Domain/Knowledge/Actions/SharingWithdrawal.php
- FOUND: app/Filament/Support/SharingWithdrawalNotification.php
- FOUND: tests/Feature/Knowledge/SharingWithdrawalTest.php
- FOUND: commit 1d257530
- FOUND: commit b06a277a
