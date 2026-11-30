---
phase: 19-folders-tags-and-version-history
verified: 2026-11-30T12:00:00Z
status: human_needed
score: 5/5 must-haves verified
covered_files:
  - .planning/phases/19-folders-tags-and-version-history/19-01-PLAN.md
  - .planning/phases/19-folders-tags-and-version-history/19-01-SUMMARY.md
  - .planning/phases/19-folders-tags-and-version-history/19-02-PLAN.md
  - .planning/phases/19-folders-tags-and-version-history/19-02-SUMMARY.md
  - .planning/phases/19-folders-tags-and-version-history/19-03-PLAN.md
  - .planning/phases/19-folders-tags-and-version-history/19-03-SUMMARY.md
  - .planning/phases/19-folders-tags-and-version-history/19-04-PLAN.md
  - .planning/phases/19-folders-tags-and-version-history/19-04-SUMMARY.md
  - .planning/phases/19-folders-tags-and-version-history/19-05-PLAN.md
  - .planning/phases/19-folders-tags-and-version-history/19-05-SUMMARY.md
  - .planning/phases/19-folders-tags-and-version-history/19-06-PLAN.md
  - .planning/phases/19-folders-tags-and-version-history/19-06-SUMMARY.md
  - .planning/phases/19-folders-tags-and-version-history/19-07-PLAN.md
  - .planning/phases/19-folders-tags-and-version-history/19-07-SUMMARY.md
  - .planning/phases/19-folders-tags-and-version-history/19-08-PLAN.md
  - .planning/phases/19-folders-tags-and-version-history/19-08-SUMMARY.md
  - .planning/phases/19-folders-tags-and-version-history/19-09-PLAN.md
  - .planning/phases/19-folders-tags-and-version-history/19-09-SUMMARY.md
  - .planning/phases/19-folders-tags-and-version-history/19-10-PLAN.md
  - .planning/phases/19-folders-tags-and-version-history/19-10-SUMMARY.md
  - .planning/phases/19-folders-tags-and-version-history/19-11-PLAN.md
  - .planning/phases/19-folders-tags-and-version-history/19-11-SUMMARY.md
  - .planning/phases/19-folders-tags-and-version-history/19-12-PLAN.md
  - .planning/phases/19-folders-tags-and-version-history/19-12-SUMMARY.md
  - app/Domain/Knowledge/Actions/DeleteFolder.php
  - app/Domain/Knowledge/Actions/MoveFolder.php
  - app/Domain/Knowledge/Actions/RedactVersion.php
  - app/Domain/Knowledge/Actions/RestoreVersion.php
  - app/Domain/Knowledge/Actions/SaveArticle.php
  - app/Domain/Knowledge/Queries/FolderTree.php
  - app/Domain/Knowledge/Support/VersionDiff.php
  - app/Filament/Resources/KnowledgeArticleResource.php
  - app/Filament/Resources/KnowledgeArticleResource/Concerns/ManagesVersionActions.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/ListArticleVersions.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/ListKnowledgeArticles.php
  - database/migrations/2026_11_26_000100_add_knowledge_organisation_and_redaction.php
covered_digest: "v4:sha256:1a055c9be9e724ada9753918258960294acca8af100519da26b3b48e29859d19"
behavior_unverified: 0
overrides_applied: 0
re_verification:
  previous_status: human_needed
  previous_score: 5/5
  gaps_closed: []
  gaps_remaining: []
  regressions: []
human_verification:
  - test: "Diff performance at the work budget (plan 19-03, OD-2)"
    expected: "5,000 completely different lines against 5,000 others open the compare page in an acceptable time. The library call alone measured 1.57 s, 10 MB peak, tooLarge=false, truncated=true, 5000 added and 5000 removed in the earlier verification; the full page request in the browser is not measured."
    why_human: "The 1.57 s figure is the CLI engine call only, not the rendered page; whether it is acceptable is an owner decision."
  - test: "Light and dark mode of the folder tree, version table, version view, diff and modals"
    expected: "Both colour modes are readable, the diff add/remove colours keep contrast, the redaction callout is legible."
    why_human: "Visual appearance."
  - test: "Long-line wrapping in the diff and the version view"
    expected: "A very long line wraps or scrolls inside the table without breaking the page width."
    why_human: "Visual layout."
  - test: "Sticky folder panel at 1280 px and the disclosure form at 800 px"
    expected: "The tree panel stays visible beside the list at 1280 px; at 800 px the tree becomes the collapsible chip/disclosure."
    why_human: "Responsive layout behaviour."
  - test: "Row menus by keyboard (folder row menu, Další akce group on the versions table)"
    expected: "Menus open, move and close by keyboard, focus returns to the trigger."
    why_human: "Keyboard accessibility."
  - test: "Loading indicator on the compare selects"
    expected: "Changing the from or to select shows a loading state until the diff is rendered."
    why_human: "Live Livewire timing."
  - test: "redactInstead link in the restore modal callout"
    expected: "When the restore modal warns about a secret, the link switches to the redaction modal of the same version."
    why_human: "Cross-modal interaction in a real browser."
  - test: "Sentry and SPA long-edit hand-over (OD-4)"
    expected: "A long edit session in SPA mode keeps the leave warning, the stale token and error reporting working after a navigation."
    why_human: "Needs a real SPA session and the error reporting service."
---

# Phase 19: Folders, Tags and Version History Verification Report

**Phase Goal:** Admin can organise articles in a folder tree with tags and client or project links, and can inspect, compare, restore and redact earlier versions of any article
**Verified:** 2026-11-30
**Status:** human_needed (all five success criteria and all eight requirements are met in code; no gaps; only browser and owner checks remain, all still pending in 19-UAT.md)
**Re-verification:** Yes. The earlier report went stale because five covered files changed after it was written. This pass re-reads those changes and re-checks that nothing Phase 19 delivers regressed.

## Stale-input Re-check

Five covered files changed after the previous report (commit f8e8c0e8). Diffed against that commit, every change comes from a later phase or from a layout fix, none touches a Phase 19 behaviour:

| File | Change since the last report | Effect on Phase 19 |
|---|---|---|
| `Actions/SaveArticle.php` | Phase 23 sharing withdrawal: `$wasShared` remembered under the article lock, `withdrawalOf()` fills a new `SaveResult::$withdrawn`. | Additive. Lock order, version check, secret scan, `syncKnowledgeTags()` (lines 145, 220, 247) and `writeRestoreMarker()` (253) are unchanged. |
| `Actions/RestoreVersion.php` | One line: passes `$result->withdrawn` into the returned `SaveResult`. | Still delegates to `SaveArticle::update()` with `restoredFromVersionNo`, so restore still adds a new version and passes the guard. |
| `Concerns/ManagesVersionActions.php` | Calls `SharingWithdrawalNotification::send($result->withdrawn)` after a restore. The class and `SharingWithdrawal` exist. | Additive notification; restore and redaction calls (lines 286, 369) unchanged. |
| `KnowledgeArticleResource.php` | Phase 23: `client_visible` added to the list select, a shared icon column, a sensitive-toggle helper text, a `shared` infolist meta key, and the `AccessRule` reason text. | Additive. Admin-only access is unchanged. |
| `Pages/ListKnowledgeArticles.php` | Right column `Group` gets `->gap(false)` (G-18-4 layout fix). | Cosmetic. The five folder actions still call `CreateFolder`, `RenameFolder`, `MoveFolder`, `DeleteFolder` (lines 207, 236, 268, 314, 350). |

Files that carry the core Phase 19 logic and did not change since the last report: `RedactVersion.php`, `FolderTree.php`, `VersionDiff.php`, `ListArticleVersions.php` and the Phase 19 migration (confirmed with `git diff --stat f8e8c0e8 HEAD`, empty). `SaveResult` has a defaulted fourth argument, so no existing caller breaks.

No code was run. DDEV is occupied by a separate full Pest run. PHPStan and Pint were not re-run here.

## Goal Achievement

### Observable Truths

| # | Truth (ROADMAP success criterion) | Status | Evidence |
|---|---|---|---|
| 1 | Admin creates, renames and moves folders in a tree; a move into the own subtree or beyond the depth cap is refused with an explanation; deleting a folder that holds articles or subfolders is refused | VERIFIED | `CreateFolder` (91 lines), `RenameFolder` (75), `MoveFolder` (130), `DeleteFolder` (109). `MoveFolder` takes a tree advisory lock, asks `FolderTree::moveRefusal()` and throws `FolderMoveRefused`, with DB trigger KP003 mapped by `refusalFor()` as backstop. `DeleteFolder` counts articles `withTrashed()` plus subfolders and throws `FolderNotEmpty`, with FK violation mapping as backstop. All four are called from `ListKnowledgeArticles`. Tests present: `FolderActionsTest`, `FolderTreeListTest` and the folder tree tests. |
| 2 | Admin files an article in a folder, gives it knowledge tags that never mix with client tags (and the reverse), browses by folder and filters by tag | VERIFIED | `SaveArticle::syncKnowledgeTags()` runs inside the save transaction on create, on a classification-only save and on a content save, and handles only `TagType::Knowledge`. Tests present: `KnowledgeTagsTest`, `KnowledgeListFiltersTest`, `ArticleLinksTest`. |
| 3 | Admin links an article to a client, a project or both; client and project pages show a Knowledge tab | VERIFIED | `ClientKnowledgeRelationManager` registered at `ClientResource.php:506`, `ProjectKnowledgeRelationManager` at `ProjectResource.php:396`. Test present: `tests/Isolation/KnowledgeTabsTest.php`. |
| 4 | Admin opens the version history, views an earlier version read-only and sees the difference between two chosen versions | VERIFIED | Routes `versions`, `compare` and `version` registered in `KnowledgeArticleResource` (lines 282-284), the compare route before the parameter route. `ListArticleVersions` (231 lines), `ViewArticleVersion` (154), `CompareArticleVersions` (202); the compare page calls `app(VersionDiff::class)->compare(...)` (line 136). Tests present: `ArticleVersionsPageTest`, `VersionComparePageTest`, `VersionDiffTest`. |
| 5 | Restoring adds a new version on top and passes the secret guard like a save; Admin can redact a secret from a stored version so it no longer appears in view, diff or restore; the redaction is logged without the value | VERIFIED | `RestoreVersion` takes the article lock, then reads the version, then calls `SaveArticle::update()` with the restore marker; the scan runs in `SaveArticle`. `RedactVersion` (294 lines, unchanged) was read in the previous pass; the modals call it at `ManagesVersionActions.php:369`. Tests present: `RestoreVersionTest`, `RedactVersionTest`, `VersionRestoreModalTest`, `VersionRedactModalTest`, `KnowledgeRestoreRedactConcurrencyTest`. |

**Score:** 5/5 truths verified (0 present but behavior-unverified). The behavior-dependent truths (refusal paths, restore versus redaction race, version immutability) have named Feature, Schema and Concurrency tests. The previous report recorded them in a green full suite (8957 passed, 3 skipped, 0 failed); a new full run is in progress separately and was not read here.

### Required Artifacts

| Artifact | Expected | Status | Details |
|---|---|---|---|
| `database/migrations/2026_11_26_000100_add_knowledge_organisation_and_redaction.php` | restore marker, `redaction_no`, setting-gated immutability, redactions table | VERIFIED | Present, unchanged since last report. |
| `Actions/{Create,Rename,Move,Delete}Folder.php`, `Queries/FolderTree.php` | folder write path and tree query | VERIFIED | Substantive, wired from the list page. |
| `Actions/{SaveArticle,RestoreVersion,RedactVersion}.php` | save seam, restore, redact | VERIFIED | Wired from the version actions concern and the create and edit screens. |
| `Support/VersionDiff.php` | diff engine | VERIFIED | Wired from the compare page. |
| `ListKnowledgeArticles`, `ListArticleVersions`, `ViewArticleVersion`, `CompareArticleVersions`, `ManagesVersionActions` | screens | VERIFIED | Substantive, no debt markers (grep over the Knowledge domain and resource). |
| Client and Project Knowledge relation managers | Knowledge tabs | VERIFIED | Registered in both resources. |

### Key Link Verification

| From | To | Via | Status |
|---|---|---|---|
| `ListKnowledgeArticles` folder actions | Create/Rename/Move/DeleteFolder | `app(...)->handle(...)` | WIRED |
| Version screens | `RestoreVersion` / `RedactVersion` | `ManagesVersionActions` lines 286, 369 | WIRED |
| `RestoreVersion` | `SaveArticle::update()` | injected save seam with `restoredFromVersionNo` | WIRED |
| Compare page | `VersionDiff` | `app(VersionDiff::class)` | WIRED |
| Client and project pages | Knowledge tab | `getRelations()` in both resources | WIRED |
| `ManagesVersionActions` | `SharingWithdrawalNotification` | restore result `withdrawn` | WIRED (Phase 23 addition, classes exist) |

### Data-Flow Trace (Level 4)

| Artifact | Data | Source | Real data | Status |
|---|---|---|---|---|
| Folder panel | `FolderTree::load()` | `knowledge_folders` plus article counts | Yes | FLOWING |
| Versions table | version rows | `knowledge_article_versions` | Yes | FLOWING |
| Diff table | two chosen bodies | DB read into `VersionDiff` | Yes | FLOWING |
| Knowledge tabs | `knowledgeArticles` relation | `knowledge_articles.client_id/project_id` | Yes | FLOWING |

### Behavioral Spot-Checks

| Behavior | Command | Result | Status |
|---|---|---|---|
| Debt markers in Phase 19 code | grep TODO/FIXME/TBD/XXX/HACK over Knowledge domain and resource | none | PASS |
| Unchanged core files since last report | `git diff --stat f8e8c0e8 HEAD` on `RedactVersion`, `FolderTree`, `VersionDiff`, migration, `ListArticleVersions` | empty | PASS |
| Full Pest suite, PHPStan, Pint | not run in this pass | n/a | SKIPPED (a full Pest run is in progress in DDEV; the last report recorded all three green) |

### Probe Execution

SKIPPED: the phase declares no probe scripts.

### Requirements Coverage

All eight IDs appear in the PLAN frontmatter and in REQUIREMENTS.md, which maps exactly ORG-01..04 and VER-02..05 to Phase 19. No orphaned requirements. REQUIREMENTS.md checkboxes and traceability rows still read Pending; the orchestrator updates them after verification.

| Requirement | Source Plans | Description | Status | Evidence |
|---|---|---|---|---|
| ORG-01 | 19-05, 19-08, 19-02 | Folder tree: create, rename, move; depth capped, cycles impossible | SATISFIED | Folder Actions, `FolderTree::moveRefusal`, KP003 trigger |
| ORG-02 | 19-05, 19-08, 19-02 | A non-empty folder cannot be deleted | SATISFIED | `DeleteFolder` counts archived articles and subfolders; FK backstop |
| ORG-03 | 19-01, 19-04, 19-08, 19-10, 19-02 | Articles filed in folders and tagged with a dedicated tag type | SATISFIED | `syncKnowledgeTags`, list filters, classification form |
| ORG-04 | 19-04, 19-07, 19-10, 19-02 | Link to client and/or project; Knowledge tab on both pages | SATISFIED | classification columns, two relation managers |
| VER-02 | 19-06 | Version history and view of an earlier version | SATISFIED | `ListArticleVersions`, `ViewArticleVersion` |
| VER-03 | 19-01, 19-04, 19-09, 19-11 | Restore creates a new version and passes the guard again | SATISFIED | `RestoreVersion` through `SaveArticle::update()` |
| VER-04 | 19-03, 19-06 | Difference between two versions | SATISFIED | `VersionDiff`, `CompareArticleVersions` |
| VER-05 | 19-01, 19-09, 19-11, 19-12 | Redact a secret that reached a stored version | SATISFIED | `RedactVersion`, trigger, redaction record, concurrency test |

### Anti-Patterns Found

None blocking. No debt markers in Phase 19 code; no stubs, placeholder returns or hardcoded-empty data flowing to the UI in the files changed since the last report.

### Code Review Findings (advisory, not gaps)

`19-REVIEW.md` (0 critical, 3 warnings, 4 info) with every finding marked open in `19-REVIEW-DISPOSITION.md`. None contradicts a success criterion or requirement, so none changes the status.

| ID | Concern | Why it is not a gap |
|---|---|---|
| WR-01 | A stale editor can overwrite a classification-only change (folder, links, tags) made in another tab, because classification-only saves do not move `version_no` or `redaction_no` | Not a success criterion; history, content and the secret guard are unaffected. Worth a follow-up, since it is a silent lost update of the Admin's own data. |
| WR-02 | `FolderName` trims ASCII whitespace only; a Unicode-space-only name may reach the DB CHECK and surface as a 500 | Edge case on a backstop path. |
| WR-03 | `CreateFolder` and `MoveFolder` do not map FK 23503 when the target parent is deleted concurrently | Needs two Admin tabs and a tiny window; the database still refuses the invalid state. |
| IN-01..IN-04 | SQLSTATE literals duplicated, title secrets not redactable (recorded decision), tag spelling-only change reported as no change, post-commit rescan unguarded | Informational. |

### Human Verification Required

19-UAT.md exists with status `testing`: all 8 items are still `[pending]` (0 passed, 0 issues). They are visual, responsive, keyboard or live-session checks that code reading cannot prove, and they are the sole reason for `human_needed`:

1. **Diff page timing at the work budget (OD-2).** 5,000 fully different lines against 5,000 others. Expected: an acceptable page time. Only the engine call was measured (1.57 s).
2. **Light and dark mode** of folder tree, versions table, version view, diff and modals.
3. **Long-line wrapping** in the diff and version view.
4. **Sticky folder panel at 1280 px and disclosure form at 800 px.**
5. **Row menus by keyboard** (folder row menu, Další akce group on the versions table).
6. **Loading indicator on the compare selects.**
7. **redactInstead link in the restore modal callout.**
8. **Sentry and SPA long-edit hand-over (OD-4).**

### Gaps Summary

No gaps. The stale-input check found that the five changed files only gained Phase 23 sharing-withdrawal plumbing and one layout fix, and the Phase 19 behaviour they carry is intact. The core redaction, folder-tree, diff and migration files are byte-identical to the last verified state. Status stays `human_needed` because of the eight pending UAT items. The advisory review warnings are open follow-ups, not blockers.

---

_Verified: 2026-11-30_
_Verifier: Claude (gsd-verifier)_
