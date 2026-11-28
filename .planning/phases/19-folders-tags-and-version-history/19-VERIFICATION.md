---
phase: 19-folders-tags-and-version-history
verified: 2026-11-28T12:00:00Z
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
covered_digest: "v4:sha256:df44098975a1025bc04fa6975704792f38e36218dbe90423f50bcdeb2ec1349d"
behavior_unverified: 0
overrides_applied: 0
re_verification:
  previous_status: gaps_found
  previous_score: 5/5
  gaps_closed:
    - "Static analysis and formatting gates (PHPStan level 8, 17 errors; Pint, 5 files) closed by commit ec03c338; `phpstan analyse` now reports no errors and `pint --test` passes"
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
**Verified:** 2026-11-28
**Status:** human_needed (all five success criteria and all eight requirements are met in code; no gaps remain; only browser and owner checks are left)
**Re-verification:** Yes, after the previous `gaps_found` report (static analysis and formatting gate)

## Previous Gap Re-check

The only gap of the previous report was the quality gate: 17 PHPStan level 8 errors and 5 Pint-flagged files in Phase 19 code (`RedactVersion`, `SaveArticle`, `ListKnowledgeArticles`, `FolderTree`, `KnowledgeArticleResource`, `ManagesVersionActions`, the page classes, `KnowledgeArticle`, two tests).

| Check | Command (DDEV) | Result |
|---|---|---|
| PHPStan level 8, whole project | `vendor/bin/phpstan analyse --no-progress --memory-limit=1G` | `[OK] No errors` |
| Pint | `vendor/bin/pint --test` | `{"tool":"pint","result":"passed"}` |

Code evidence of the fixes, checked by reading the files rather than from the commit message:

- `RedactVersion.php` lines 113-117: the `preg_split` result is checked for `false` and a `RuntimeException` is thrown, so `$parts` is a real array before `selectLines()` (docblock `array<int, string>`). The earlier line 114 type error cannot recur.
- `ListKnowledgeArticles::folderMissing()` (line 535) is now typed `never` and ends in `throw new Cancel`.
- `SaveArticle` compiles clean under level 8 with the Tag handling (`syncKnowledgeTags`, lines 145, 217, 244).
- The whole-project PHPStan run covers the other files named in the old gap list, and it is clean, so those are closed too.

Gap status: CLOSED. No regressions found in the truths below. The migration file, folder Actions, `RestoreVersion`, `VersionDiff`, the two relation managers and the version pages are all present and unchanged in role.

## Goal Achievement

### Observable Truths

| # | Truth (ROADMAP success criterion) | Status | Evidence |
|---|---|---|---|
| 1 | Admin creates, renames and moves folders in a tree; a move into the own subtree or beyond the depth cap is refused with an explanation; deleting a folder that holds articles or subfolders is refused | VERIFIED | `CreateFolder`, `RenameFolder`, `MoveFolder`, `DeleteFolder` exist and are substantive (130, 109, 91 and 75 lines). Each is called from `ListKnowledgeArticles` actions (lines 234, 266, 312, 348) after a `$folder === null` guard routed to `folderMissing()`. `FolderTree::moveRefusal` covers cycle and depth, with the DB trigger KP003 and the unique index as backstop. `DeleteFolder` counts articles `withTrashed()` and subfolders and refuses with `FolderNotEmpty`. Tests present: `FolderActionsTest`, `FolderTreeActionsTest`, `FolderTreeTest`, `FolderTreeListTest`; full suite green (8957 passed, 3 skipped, 0 failed). |
| 2 | Admin files an article in a folder, gives it knowledge tags that never mix with client tags (and the reverse), browses by folder and filters by tag | VERIFIED | `SaveArticle::syncKnowledgeTags()` is called in create (line 145), the classification-only path (217) and the content-change path (244), all inside the save transaction, and writes only `TagType::Knowledge` tags. `KnowledgeTagsTest`, `KnowledgeArticleTagsTest`, `KnowledgeListFiltersTest`, `ArticleClassificationFormTest`, `SaveArticleClassificationTest` cover isolation in both directions, the folder subtree filter and the AND tag filter. |
| 3 | Admin links an article to a client, a project or both; client and project pages show a Knowledge tab | VERIFIED | `ClientKnowledgeRelationManager` registered at `ClientResource.php:506`, `ProjectKnowledgeRelationManager` at `ProjectResource.php:396`; classification columns written by `SaveArticle`, DB CHECK as backstop. Tests: `KnowledgeTabsTest`, `ArticleLinksTest`, Isolation tests (Partner sees none). |
| 4 | Admin opens the version history, views an earlier version read-only and sees the difference between two chosen versions | VERIFIED | Pages `ListArticleVersions` (231 lines), `ViewArticleVersion` (154), `CompareArticleVersions` (202) present; `VersionDiff` (198 lines) over `sebastian/diff` with row cap and compared-line budget. Tests: `ArticleVersionsPageTest`, `VersionComparePageTest`, `VersionDiffViewTest`, `VersionDiffTest`. |
| 5 | Restoring adds a new version on top and passes the secret guard like a save; Admin can redact a secret from a stored version so it no longer appears in view, diff or restore; the redaction is logged without the value | VERIFIED | `RestoreVersion` (95 lines) delegates to `SaveArticle::update()` with the restore marker. `RedactVersion` read in full: article lock then version lock, `set_config('kokpit.redacting_knowledge_version','on',true)` around two query-builder updates only, switched off again, one append-only `KnowledgeVersionRedaction` row with `reason_length` only (the reason variable is nulled right after its length is taken), activity row `version_redacted` with numbers and flags only, `redaction_no` raised when the current version is redacted, image reference rows pruned. Tests: `RestoreVersionTest`, `RedactVersionTest`, `RedactVersionImagesTest`, `VersionRestoreModalTest`, `VersionRedactModalTest`, `KnowledgeRestoreRedactConcurrencyTest` (race path proved with real processes). |

**Score:** 5/5 truths verified (0 present but behavior-unverified). The behavior-dependent truths (1 refusal paths, 5 restore/redact race and immutability) are exercised by passing Feature, Arch, Schema and Concurrency tests inside the green full-suite run provided as evidence (8957 passed, 3 skipped, 0 failed). The suite was not re-run here.

### Required Artifacts

| Artifact | Expected | Status | Details |
|---|---|---|---|
| `database/migrations/2026_11_26_000100_add_knowledge_organisation_and_redaction.php` | restore marker, `redaction_no`, setting-gated immutability, redactions table | VERIFIED | Present; named in the covered inputs. |
| `app/Domain/Knowledge/Actions/{Create,Rename,Move,Delete}Folder.php`, `Queries/FolderTree.php` | folder write path and tree query | VERIFIED | Substantive and wired from the list page. |
| `app/Domain/Knowledge/Actions/{SaveArticle,RestoreVersion,RedactVersion}.php` | save seam, restore, redact | VERIFIED | Wired from the version actions concern and the edit and create screens. |
| `app/Domain/Knowledge/Support/VersionDiff.php` | diff engine | VERIFIED | Wired from the compare page. |
| `ListKnowledgeArticles`, `ListArticleVersions`, `ViewArticleVersion`, `CompareArticleVersions`, `ManagesVersionActions` | screens | VERIFIED | Substantive; no debt markers (grep). |
| Client and Project Knowledge relation managers | Knowledge tabs | VERIFIED | Registered in both resources. |

### Key Link Verification

| From | To | Via | Status |
|---|---|---|---|
| `ListKnowledgeArticles` folder actions | Create/Rename/Move/DeleteFolder | `app(...)->handle(...)` inside `guarded()` | WIRED |
| Version screens | `RestoreVersion` / `RedactVersion` | `ManagesVersionActions` | WIRED |
| `RestoreVersion` | `SaveArticle::update()` | injected save seam with restore marker | WIRED |
| `RedactVersion` | DB immutability trigger | transaction-local `set_config`, switched off again before commit | WIRED |
| Compare page | `VersionDiff` | `app(VersionDiff::class)` | WIRED |
| Client and project pages | Knowledge tab | `getRelations()` in both resources | WIRED |

### Data-Flow Trace (Level 4)

| Artifact | Data | Source | Real data | Status |
|---|---|---|---|---|
| Folder panel | `FolderTree::load()` | `knowledge_folders` plus article counts | Yes | FLOWING |
| Versions table | version rows | `knowledge_article_versions` | Yes | FLOWING |
| Diff table | two chosen bodies | DB read, `VersionDiff` | Yes | FLOWING |
| Knowledge tabs | `knowledgeArticles` relation | `knowledge_articles.client_id/project_id` | Yes | FLOWING |

### Behavioral Spot-Checks

| Behavior | Command | Result | Status |
|---|---|---|---|
| Full Pest suite (provided evidence, not re-run) | `pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency` in DDEV | 8957 passed, 3 skipped, 0 failed | PASS (taken as given) |
| PHPStan level 8 | `phpstan analyse` | No errors | PASS |
| Pint | `pint --test` | passed | PASS |
| Debt markers in Phase 19 code | grep TODO/FIXME/TBD/XXX/HACK over Knowledge domain, resource and views | none | PASS |

### Probe Execution

SKIPPED: the phase declares no probe scripts.

### Requirements Coverage

All eight IDs appear in the PLAN frontmatter and in REQUIREMENTS.md; REQUIREMENTS.md maps exactly ORG-01..04 and VER-02..05 to Phase 19 and no plan omits one. No orphaned requirements. (The REQUIREMENTS.md checkboxes and traceability rows still read Pending; the orchestrator updates them after verification.)

| Requirement | Source Plans | Description | Status | Evidence |
|---|---|---|---|---|
| ORG-01 | 19-05, 19-08, 19-02 | Folder tree: create, rename, move; depth capped, cycles impossible | SATISFIED | Folder Actions, KP003 trigger, `FolderTree` move rule |
| ORG-02 | 19-05, 19-08, 19-02 | A non-empty folder cannot be deleted | SATISFIED | `DeleteFolder` counts archived articles and subfolders; FK RESTRICT backstop |
| ORG-03 | 19-01, 19-04, 19-08, 19-10, 19-02 | Articles filed in folders and tagged with a dedicated tag type | SATISFIED | `syncKnowledgeTags`, list filters, classification form |
| ORG-04 | 19-04, 19-07, 19-10, 19-02 | Link to client and/or project; Knowledge tab on both pages | SATISFIED | classification columns, two relation managers |
| VER-02 | 19-06 | Version history and view of an earlier version | SATISFIED | `ListArticleVersions`, `ViewArticleVersion` |
| VER-03 | 19-01, 19-04, 19-09, 19-11 | Restore creates a new version and passes the guard again | SATISFIED | `RestoreVersion` through `SaveArticle::update()` |
| VER-04 | 19-03, 19-06 | Difference between two versions | SATISFIED | `VersionDiff`, `CompareArticleVersions` |
| VER-05 | 19-01, 19-09, 19-11, 19-12 | Redact a secret that reached a stored version | SATISFIED | `RedactVersion`, trigger, redaction record, concurrency test |

### Anti-Patterns Found

None blocking. No TODO, FIXME, TBD, XXX or HACK markers in Phase 19 code; no stubs, placeholder returns or hardcoded-empty data flowing to the UI.

### Code Review Findings (advisory, not gaps)

`19-REVIEW.md` (0 critical, 3 warnings, 4 info) and `19-REVIEW-DISPOSITION.md` (all open) are accepted as advisory. None contradicts a roadmap success criterion or a requirement, so they do not change the status. They are listed so the owner can schedule them:

| ID | Concern | Why it is not a gap |
|---|---|---|
| WR-01 | A stale editor can overwrite a classification-only change (folder, links, tags) made in another tab, because classification-only saves do not move `version_no` or `redaction_no` | Not a success criterion; history, content and secret guard are unaffected. Worth a follow-up, since it is a silent lost update in the Admin's own data. |
| WR-02 | `FolderName` trims ASCII whitespace only; a Unicode-space-only name may reach the DB CHECK and surface as a 500 | Edge case on a backstop path; the Admin-facing refusal rules in the criteria hold. |
| WR-03 | `CreateFolder` and `MoveFolder` do not map FK 23503 when the target parent is deleted concurrently | Needs two Admin tabs and a tiny window; refusal of the invalid state is still guaranteed by the database. |
| IN-01..IN-04 | SQLSTATE literals duplicated, title secrets not redactable (recorded decision), tag spelling-only change reported as no change, post-commit rescan unguarded | Informational. |

### Human Verification Required

These items are visual, responsive, keyboard or live-session behaviour that code reading cannot prove. They are listed in the frontmatter `human_verification` list and also here:

1. **Diff page timing at the work budget (OD-2).** Open the compare page for 5,000 fully different lines against 5,000 others. Expected: an acceptable page time. Why human: only the engine call was measured (1.57 s), not the rendered page, and acceptability is an owner decision.
2. **Light and dark mode** of the folder tree, versions table, version view, diff and modals. Expected: readable in both, diff colours keep contrast, redaction callout legible.
3. **Long-line wrapping** in the diff and the version view. Expected: wraps or scrolls inside the table without breaking page width.
4. **Sticky folder panel at 1280 px and disclosure form at 800 px.** Expected: panel visible beside the list at 1280 px; collapsible chip/disclosure at 800 px.
5. **Row menus by keyboard** (folder row menu, Další akce group on the versions table). Expected: open, move and close by keyboard, focus returns to the trigger.
6. **Loading indicator on the compare selects.** Expected: a loading state until the diff is rendered.
7. **redactInstead link in the restore modal callout.** Expected: the link switches to the redaction modal of the same version.
8. **Sentry and SPA long-edit hand-over (OD-4).** Expected: leave warning, stale token and error reporting keep working after a navigation in a long SPA edit session.

### Gaps Summary

No gaps. The quality-gate gap from the previous report is closed: PHPStan level 8 and Pint are both clean on the current tree, and the changed files (`RedactVersion`, `SaveArticle`, `ListKnowledgeArticles`) were re-read and behave as the success criteria require. Every success criterion and all eight requirements (ORG-01..04, VER-02..05) are delivered and wired, backed by the green full suite. The status is `human_needed` solely because of the eight browser and owner checks above; the three open review warnings are advisory follow-ups.

---

_Verified: 2026-11-28_
_Verifier: Claude (gsd-verifier)_
