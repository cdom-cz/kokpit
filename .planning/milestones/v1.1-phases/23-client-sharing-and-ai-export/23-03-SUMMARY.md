---
phase: 23-client-sharing-and-ai-export
plan: 03
subsystem: knowledge-sharing
tags: [laravel, filament, header-actions, locked-row, activity-log, pest]

requires:
  - phase: 23-01
    provides: KnowledgeArticlePolicy with the share ability (false for every Partner, the Admin through before())
  - phase: 23-02
    provides: the Czech copy under knowledge.sharing.* (PD-23-9)
provides:
  - "ShareArticle: the locked-row share write and the one eligibility rule canBeShared()"
  - "StopSharingArticle: the locked-row stop-sharing write"
  - "SharingNotAllowed: the refusal of an article that no longer qualifies"
  - "ArticleScreens::shareAction() and stopSharingAction(), the D-05 archive and restore confirmations, the edit hint under the client select"
  - "the Sdíleno s klientem badge in the meta line and the Sdíleno icon column in the Admin list"
affects: [23-04, 23-05, 23-07, 23-08]

actuals:
  tokens: 13000
  tasks: 3
  commits: 3
plan_head_before: fbdcc0a021a7976b0d347161c2a41958aa938abd
plan_head_after: df405d8d8a45fa1f4050ce0eb7730a13d0858f55

tech-stack:
  added: []
  patterns:
    - "a flag-only write outside SaveArticle: authorise, scoped lockForUpdate()->firstOrFail(), recheck on the locked row, forceFill of one column, and the model allowlist writes the one metadata activity row"
    - "a conditional confirmation dialog: requiresConfirmation(closure) plus modalHeading and modalDescription closures that return null when the dialog is not wanted (Filament opens a modal for any non-empty custom heading or description)"

key-files:
  created:
    - app/Domain/Knowledge/Actions/ShareArticle.php
    - app/Domain/Knowledge/Actions/StopSharingArticle.php
    - app/Domain/Knowledge/Exceptions/SharingNotAllowed.php
    - tests/Feature/Knowledge/ShareArticleTest.php
    - tests/Feature/Knowledge/ShareActionScreenTest.php
  modified:
    - app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
    - app/Filament/Resources/KnowledgeArticleResource/Pages/ViewKnowledgeArticle.php
    - app/Filament/Resources/KnowledgeArticleResource.php
    - resources/views/filament/knowledge/article-meta.blade.php

key-decisions:
  - "No new decision: R-23-03-1 to R-23-03-10 were applied as written; the deviations below only concern how a rule is tested or expressed in Filament"

requirements-completed: [SHARE-01, SEC-04]

status: complete
completed: 2026-11-29
commits: 3
---

# Phase 23 Plan 03: The Admin's sharing switch Summary

**Two locked-row Actions (`ShareArticle`, `StopSharingArticle`) outside the save path, the header actions Sdílet s klientem and Ukončit sdílení with their confirmation dialogs, the shared badge and list icon, the D-05 wording on archive and restore, and the edit hints that a save can end the sharing.**

## Accomplishments

- `ShareArticle::canBeShared()` is the single eligibility rule (kind general, client link, not sensitive, not archived). The header action shows by it and `handle()` re-checks it on the locked row, so a sensitive mark that wins the race is refused with `SharingNotAllowed` and nothing is written (SEC-04); the DB CHECK stays the backstop. Both Actions authorise `share` (Admin only), write only `client_visible` through `forceFill`, never touch title, body, `version_no` or `edited_at`, never run the stale check or the secret guard, and rely on the model allowlist for the one metadata activity row (an unchanged flag is not dirty, so a repeat writes nothing).
- `ArticleScreens::shareAction()` (`shareWithClient`) and `stopSharingAction()` (`stopSharing`): gray, confirmation dialog at `Width::Large`, description filled with the client name (read `withTrashed()`), success titles from `knowledge.sharing.*`. A failure notification (danger for share, warning with the existing archived-meanwhile title for stop) names no title, client or id. Both are placed after the edit button in `ViewKnowledgeArticle::getHeaderActions()`; `ViewIncident` and `ViewIncidentPage` inherit them hidden by `canBeShared()`, `ViewRetrospective` is unchanged.
- Visible state: `article-meta` shows the success badge Sdíleno s klientem (new `$shared` data, default false so other resources need no change); the list select gains `client_visible` and an `IconColumn` with the share icon and tooltip for shared rows only.
- D-05: the archive dialog of a shared article says the client stops seeing it; restoring a shared archived article asks for confirmation with the D-05 text and keeps the flag (`RestoreArticle` unchanged); an unshared one restores without a dialog.
- Edit hints: the sensitive toggle appends `helper_sensitive`, and the client select gets `helper_client`, only for a shared article. No kind helper (PD-23-1). The access reason of `KnowledgeArticleResource` is reworded (PD-23-15).

## Task Commits

1. Task 1 (tracer): `d0d44766` feat(knowledge): share a general article with its client from the view screen
2. Task 2: `398b824d` feat(knowledge): stop sharing and show the shared state of an article
3. Task 3: `df405d8d` feat(knowledge): tell the Admin what archive, restore and edit do to a shared article

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 1 - Bug avoided] Conditional restore dialog needs null heading and description for an unshared article**
- **Found during:** Task 3
- **Issue:** R-23-03-7 sets `modalHeading` and `modalDescription` on the restore action together with a conditional `requiresConfirmation()`. In Filament, `shouldOpenModal()` is true for any non-empty custom heading or description, so setting them as plain strings would open a dialog for an unshared article too, against D-05 and the plan's behavior list.
- **Fix:** both are closures that return the sharing text for a shared `KnowledgeArticle` and `null` otherwise; `requiresConfirmation()` is the closure of R-23-03-7.
- **Files modified:** app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
- **Commit:** df405d8d

**2. [Test design] The screen-failure tests call the action directly instead of mounting the modal first**
- **Found during:** Task 2
- **Issue:** the behavior list says: mount the share modal, change the article in a system run, then `callMountedAction()` expects the danger notification. Filament's `isDisabled()` returns true for a hidden action, and the page re-hydrates the record on the second request, so a article that became sensitive or archived hides the action and the call is silently ignored (still nothing written, but no notification is sent). The notification is the defence for the window between the `visible()` check and the row lock inside one request.
- **Fix:** the tests keep a stale instance read before the change, resolve the action with `->livewire(...)->record($stale)` and call `call()` (catching `Cancel`), then assert the notification and the unchanged flag. Same for share-after-archive and stop-after-archive.
- **Files modified:** tests/Feature/Knowledge/ShareActionScreenTest.php
- **Commit:** 398b824d

**3. [Scope grouping] The Task 3 hunks were separated from Task 2 by hand**
- ArticleScreens.php and KnowledgeArticleResource.php hold hunks of both tasks; the Task 3 hunks were taken out for the Task 2 commit and restored for the Task 3 commit, so each commit is self-consistent.

## Verification Status

Per the project rule (worktree, shared database) no Pest run, migration or PHPStan run happened in the worktree (no `vendor/` there). Done in the worktree: `php -l` on every touched file, Pint (the main checkout's binary on the worktree files, passed), the plan's grep acceptance checks (`canBeShared` 1, `activity()` 0 in ShareArticle, `final class StopSharingArticle` 1, `shareAction` and `stopSharingAction` 1 each, `IconColumn::make('client_visible')` 1, `heroicon-o-share` 1, `^it(` in ShareArticleTest 9, `restore_heading`, `archive_description`, `helper_client`, `helper_sensitive` 1 each, the old Phase 23 reason 0), `scripts/check-sensitive.sh` and the lefthook hook (sensitive-content, gitleaks) on every commit.

To run after the wave 2 merge on the HEAD branch in DDEV, one process at a time, never `--parallel`:

`ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/ShareArticleTest.php tests/Feature/Knowledge/ShareActionScreenTest.php tests/Feature/Knowledge/ArchiveArticleTest.php tests/Feature/Knowledge/EditKnowledgeArticleTest.php tests/Feature/Knowledge/KnowledgeArticleResourceTest.php tests/Arch/KnowledgeSeamTest.php tests/Feature/Schema/KnowledgeTablesTest.php`

Points worth watching in that run (assumptions I could not execute): the `ViewIncident` and `ViewIncidentPage` Livewire mounts use `record` as the key (taken from the existing tests); `assertTableColumnStateSet('client_visible', ...)` and the column `getTooltip()` on an `IconColumn`; the `Notification::assertNotified()` static after a direct `Action::call()`; `mountAction('restore')` opening the dialog only for a shared article; the edit-screen helper text found by `assertSee` (Filament 5 renders it in the below-content schema, as the existing classification test relies on).

## Known Stubs

None.

## Threat Flags

None. The change adds two Admin-only write paths inside the plan's threat model (T-23-09 to T-23-12): the recheck on the locked row, the `share` ability, the metadata-only activity row and fixed notification texts are all in place and covered by tests.

## Self-Check: PASSED

- Files exist: ShareArticle.php, StopSharingArticle.php, SharingNotAllowed.php, ShareArticleTest.php, ShareActionScreenTest.php and the four modified files.
- Commits `d0d44766`, `398b824d`, `df405d8d` are ancestors of HEAD.
