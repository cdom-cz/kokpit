---
phase: 19-folders-tags-and-version-history
reviewed: 2026-11-28T00:00:00Z
depth: standard
files_reviewed: 41
files_reviewed_list:
  - app/Domain/Knowledge/Actions/ArticleClassification.php
  - app/Domain/Knowledge/Actions/ArticleInput.php
  - app/Domain/Knowledge/Actions/CreateFolder.php
  - app/Domain/Knowledge/Actions/DeleteFolder.php
  - app/Domain/Knowledge/Actions/FolderName.php
  - app/Domain/Knowledge/Actions/MoveFolder.php
  - app/Domain/Knowledge/Actions/ReasonText.php
  - app/Domain/Knowledge/Actions/RedactResult.php
  - app/Domain/Knowledge/Actions/RedactVersion.php
  - app/Domain/Knowledge/Actions/RedactionLines.php
  - app/Domain/Knowledge/Actions/RenameFolder.php
  - app/Domain/Knowledge/Actions/RestoreVersion.php
  - app/Domain/Knowledge/Actions/SaveArticle.php
  - app/Domain/Knowledge/Enums/RedactionScope.php
  - app/Domain/Knowledge/Exceptions/FolderMoveRefused.php
  - app/Domain/Knowledge/Exceptions/StaleArticle.php
  - app/Domain/Knowledge/Models/KnowledgeArticle.php
  - app/Domain/Knowledge/Models/KnowledgeArticleVersion.php
  - app/Domain/Knowledge/Models/KnowledgeFolder.php
  - app/Domain/Knowledge/Models/KnowledgeVersionRedaction.php
  - app/Domain/Knowledge/Queries/FolderTree.php
  - app/Domain/Knowledge/Support/DiffRow.php
  - app/Domain/Knowledge/Support/VersionDiff.php
  - app/Domain/Knowledge/Support/VersionDiffResult.php
  - app/Filament/Resources/ClientResource.php
  - app/Filament/Resources/ClientResource/RelationManagers/ClientKnowledgeRelationManager.php
  - app/Filament/Resources/KnowledgeArticleResource.php
  - app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
  - app/Filament/Resources/KnowledgeArticleResource/Concerns/ManagesVersionActions.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/CompareArticleVersions.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/CreateKnowledgeArticle.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/EditKnowledgeArticle.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/ListArticleVersions.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/ListKnowledgeArticles.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/ViewArticleVersion.php
  - app/Filament/Resources/ProjectResource.php
  - app/Filament/Resources/ProjectResource/RelationManagers/ProjectKnowledgeRelationManager.php
  - app/Providers/AccessServiceProvider.php
  - app/Providers/KnowledgeServiceProvider.php
  - database/migrations/2026_11_26_000100_add_knowledge_organisation_and_redaction.php
  - resources/views/filament/knowledge/ (article-meta, folder-tree, redaction-preview, version-compare, version-diff, version-view)
  - tests/Concurrency/KnowledgeRestoreRedactConcurrencyTest.php (and the two workers, skimmed)
findings:
  critical: 0
  warning: 3
  info: 4
  total: 7
  necessity: 0
status: issues_found
---

# Phase 19: Code Review Report

**Reviewed:** 2026-11-28
**Depth:** standard
**Files Reviewed:** 41 (source in full; tests skimmed for reliability only)
**Status:** issues_found

## Summary

Phase 19 adds the folder tree and its four Actions, knowledge tags and links, the version history screens, the line diff, the restore Action and the controlled redaction of stored versions. The implementation is carefully built. The points below were checked and hold:

- Lock order is consistent: article row first, then version row, in RedactVersion, RestoreVersion and SaveArticle.
- The redaction trigger compares the whole row as jsonb minus `body_md`, and the setting is switched off again inside the same transaction.
- The redaction reason text never reaches a table, an activity row, an exception or a result.
- Folder cycle and depth rules are enforced in PHP and again by the DB trigger. The advisory lock is shared with the trigger.
- Every view escapes stored text. The folder ids interpolated into Alpine and Livewire expressions are UUIDs read from the database.
- The Partner policies and `DeniesPartners` scopes cover every new model. The knowledge tag type is excluded from the Partner tag scope.
- The `lang/cs/knowledge.php` keys used by the reviewed code all exist. `scripts/check-sensitive.sh` is clean, and no unused imports were found in the reviewed files.

No critical issues were found. Three warnings concern a lost-update path on the article classification, a gap between the PHP and DB folder-name rules, and unmapped foreign key races in the folder Actions. Four info items follow. The necessity rubric was read; no necessity finding is reported. Neither the test suite nor the migrations were run, as instructed.

## Warnings

### WR-01: A save from a stale editor silently reverts a classification change (folder, links, tags)

**File:** `app/Domain/Knowledge/Actions/SaveArticle.php:186-245` (with `app/Filament/Resources/KnowledgeArticleResource/Pages/EditKnowledgeArticle.php:149-160`)
**Issue:** The stale check compares only `version_no` and `redaction_no`. A classification-only change deliberately writes no version (`SaveOutcome::ClassificationChanged`, lines 209-220), so it moves neither token. The edit page always builds a non-null `ArticleClassification` from its form state, and a content-changing `update()` writes `folder_id`, `client_id`, `project_id` and the tags unconditionally from it (lines 240-245).

Sequence:
1. Tab A and tab B open the editor at version 1 with folder X.
2. Tab A changes the folder to Y and saves. The result is ClassificationChanged and the version stays 1.
3. Tab B edits the body and saves with `loadedVersion = 1`. The check passes and the article is written with folder X and the old tags, so tab A's change is lost without any notice.

The same happens in the no-change branch (lines 206-229) when tab B submits an unchanged text with its old classification: `classificationDiffers()` is true and the old values overwrite the new ones. D-09 promises "no overwrite", and this path overwrites without a warning.
**Fix:** Make the classification part of the optimistic-lock token. For example, add a `classification_no` counter (or reuse `updated_at`) that every write of the classification bumps. `EditKnowledgeArticle` would lock its value in `mount()` next to `$loadedVersion`, and `SaveArticle::update()` would refuse with `StaleArticle` when it differs. A cheaper variant: the page also locks the classification it loaded, and `update()` takes a null classification when the submitted one equals the loaded one, so an untouched classification is never written (`$classification = $input->classification?->equals($loaded) ? null : $input->classification`).

### WR-02: Folder-name rule is weaker than the DB CHECK, and the DB refusal is not mapped

**File:** `app/Domain/Knowledge/Actions/FolderName.php:26-41`, `app/Domain/Knowledge/Actions/CreateFolder.php:74-90`, `app/Domain/Knowledge/Actions/RenameFolder.php:66-72`
**Issue:** `FolderName::from()` uses PHP `trim()`, which strips ASCII whitespace only. The database CHECK `knowledge_folders_name_check` (`name ~ '[^[:space:]]'`, migration `2026_11_25_000300`) is the declared backstop for blank names. If the database treats Unicode spaces such as U+2003 or U+3000 as `[:space:]`, a name made only of such characters passes PHP and is refused by the DB with SQLSTATE 23514. Whether it fires depends on the database locale and collation provider. Both Actions rethrow every SQLSTATE except 23505 and KP003, so the Admin gets an unhandled `QueryException` (HTTP 500) instead of the `name_required` field error. The docblock of `FolderName` calls the CHECK "the backstop", but nothing translates it.
**Fix:** Validate in PHP with the same Unicode-aware rule, and map 23514 as a safety net:
```php
$name = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $name) ?? '';
if ($name === '') { throw ValidationException::withMessages(['name' => __('knowledge.folders.errors.name_required')]); }
```
In the three `catch (QueryException)` blocks, map `23514` to the same `name_required` error.

### WR-03: A concurrent delete of the target folder turns create-subfolder and move into a raw 500

**File:** `app/Domain/Knowledge/Actions/CreateFolder.php:54-90`, `app/Domain/Knowledge/Actions/MoveFolder.php:57-109`
**Issue:** Both Actions check that the parent exists in `FolderTree::load()` under the tree advisory lock. `DeleteFolder` does not take that lock; it only locks the folder row. If the parent is deleted and committed between the check and the INSERT or UPDATE, the foreign key refuses the write with 23503. For `CreateFolder` this happens after the KP003 trigger has run, which cannot detect a missing parent. Neither `catch (QueryException)` block handles 23503 (CreateFolder maps 23505 and KP003, MoveFolder maps KP003 and 23505), so the error is rethrown as a 500. The race the other way round (a delete waiting on a move or create) is handled through `DeleteFolder::refusalFor()`. The window is small and needs two Admin tabs, but the Actions are documented as handling the foreign-key backstop.
**Fix:** Either lock the parent row in the same transaction (`KnowledgeFolder::query()->whereKey($parentId)->lockForShare()->first()`, or `lockForUpdate()`) before the tree check, or map `SqlState::FOREIGN_KEY` to `ModelNotFoundException` for `KnowledgeFolder`, which `ListKnowledgeArticles::guarded()` already turns into the "folder is gone" notice.

## Info

### IN-01: SQLSTATE literals duplicated across four Actions, and a Knowledge-to-Finance dependency

**File:** `app/Domain/Knowledge/Actions/CreateFolder.php:25-27`, `MoveFolder.php:34-36`, `RenameFolder.php:25`, `DeleteFolder.php:30`
**Issue:** `'23505'`, `'KP003'`, `'23001'` and `'23503'` are declared as private constants in each class. All four Actions also import `App\Domain\Finance\Support\SqlState`, a helper whose docblock says it exists for the finance Actions. `SqlState` already holds `FOREIGN_KEY` (23503), which `DeleteFolder` redeclares in its own list.
**Fix:** Move the SQLSTATE helper to `App\Domain\Shared\Database` and give it the missing constants (`UNIQUE_VIOLATION`, `RESTRICT_VIOLATION`, `TREE_GUARD`). Use them from all Actions.

### IN-02: A secret that reaches a version title cannot be removed from history

**File:** `app/Domain/Knowledge/Actions/RedactVersion.php:28-30`, `SaveArticle.php:61-62`
**Issue:** The title is never scanned (D-02) and is explicitly never redacted. The migration's immutability trigger also refuses a title change. A secret pasted into a title therefore stays in every version row that carries it, with no controlled removal path, which is the very case VER-05 exists for. This is a recorded decision, not a defect in the code, but the residual risk is not stated in the user-facing copy (`knowledge.redact.*`).
**Fix:** Either mention in the redaction modal that titles cannot be redacted, or record a follow-up to allow a title scope in the redaction trigger (change `title` and `body_md` only) with its own `scope` value.

### IN-03: Tag spelling changes alone are reported as "no changes"

**File:** `app/Domain/Knowledge/Actions/SaveArticle.php:299-322`, `:333-344`
**Issue:** `classificationDiffers()` compares tag names lower-cased, and `syncKnowledgeTags()` maps a typed name to the stored spelling of an existing tag. Changing `api` to `API` on an article therefore yields `SaveOutcome::Unchanged` ("no changes") and nothing is stored. This follows from the case-insensitive design, but the Admin is told nothing was changed with no hint why.
**Fix:** Accept the behaviour and say so in the tags helper text (`knowledge.tags.helper`), or compare by exact spelling and let the save rename the tag link.

### IN-04: The post-commit rescan in RedactVersion is not guarded

**File:** `app/Domain/Knowledge/Actions/RedactVersion.php:196-199`, `ManagesVersionActions.php:364-387`
**Issue:** `$this->scanner->scan($body)` runs after the irreversible commit. `SecretScanner::scan()` can throw `RuntimeException` (non-UTF-8 text, pattern engine failure; `SecretScanner.php:191,245,259,646`). `runRedaction()` catches only `ValidationException` and `ArticleWriteFailed`, so such a failure would show a 500 for a redaction that was committed, and a retry then answers "nothing to redact". The condition is practically unreachable, because every stored body already passed the same scanner at save time and a redaction only replaces lines with the marker. It remains an irreversible step followed by an unguarded step.
**Fix:** Wrap the rescan in `try { ... } catch (RuntimeException) { $remaining = []; }` and report the redaction as done, or return a flag that tells the notification the rescan could not run.

---

_Reviewed: 2026-11-28_
_Reviewer: Claude (gsd-code-reviewer)_
_Depth: standard_
