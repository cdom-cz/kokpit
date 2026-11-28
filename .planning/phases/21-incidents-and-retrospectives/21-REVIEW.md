---
phase: 21-incidents-and-retrospectives
reviewed: 2026-11-28T00:00:00Z
depth: standard
files_reviewed: 71
files_reviewed_list:
  - app/Domain/Knowledge/Actions/AddIncidentPage.php
  - app/Domain/Knowledge/Actions/ArticleKindColumns.php
  - app/Domain/Knowledge/Actions/ChangeIncidentActions.php
  - app/Domain/Knowledge/Actions/ChangeIncidentCauses.php
  - app/Domain/Knowledge/Actions/ChangeIncidentFollowUps.php
  - app/Domain/Knowledge/Actions/ChangeIncidentTimeline.php
  - app/Domain/Knowledge/Actions/Concerns/ChangesIncidentEntries.php
  - app/Domain/Knowledge/Actions/CreateRetrospective.php
  - app/Domain/Knowledge/Actions/CreateTaskFromFollowUp.php
  - app/Domain/Knowledge/Actions/FollowUpTaskResult.php
  - app/Domain/Knowledge/Actions/IncidentDetails.php
  - app/Domain/Knowledge/Actions/IncidentEntryGuard.php
  - app/Domain/Knowledge/Actions/IncidentEntryText.php
  - app/Domain/Knowledge/Actions/RefreshRetrospectiveOverview.php
  - app/Domain/Knowledge/Actions/RestoreArticle.php
  - app/Domain/Knowledge/Actions/RetrospectiveOverviewBuilder.php
  - app/Domain/Knowledge/Actions/RetrospectiveResult.php
  - app/Domain/Knowledge/Actions/SaveArticle.php
  - app/Domain/Knowledge/Actions/UpdateIncidentDetails.php
  - app/Domain/Knowledge/Enums/CauseState.php
  - app/Domain/Knowledge/Enums/FollowUpStatus.php
  - app/Domain/Knowledge/Enums/IncidentPageType.php
  - app/Domain/Knowledge/Enums/IncidentSeverity.php
  - app/Domain/Knowledge/Enums/IncidentStatus.php
  - app/Domain/Knowledge/Exceptions/IncidentEntryGuardRefused.php
  - app/Domain/Knowledge/Exceptions/InvalidRetrospectiveSection.php
  - app/Domain/Knowledge/Exceptions/RetrospectiveAlreadyLive.php
  - app/Domain/Knowledge/Models/IncidentAction.php
  - app/Domain/Knowledge/Models/IncidentCause.php
  - app/Domain/Knowledge/Models/IncidentFollowUp.php
  - app/Domain/Knowledge/Models/IncidentTimelineEntry.php
  - app/Domain/Knowledge/Models/KnowledgeArticle.php
  - app/Domain/Knowledge/Models/RetrospectiveTimeOverview.php
  - app/Domain/Knowledge/Support/IncidentTime.php
  - app/Domain/Knowledge/Support/RetrospectiveSections.php
  - app/Filament/Resources/IncidentResource.php
  - app/Filament/Resources/IncidentResource/Concerns/GuardsEntrySecrets.php
  - app/Filament/Resources/IncidentResource/Pages/CompareIncidentVersions.php
  - app/Filament/Resources/IncidentResource/Pages/CreateIncident.php
  - app/Filament/Resources/IncidentResource/Pages/EditIncident.php
  - app/Filament/Resources/IncidentResource/Pages/ListIncidentVersions.php
  - app/Filament/Resources/IncidentResource/Pages/ListIncidents.php
  - app/Filament/Resources/IncidentResource/Pages/ViewIncident.php
  - app/Filament/Resources/IncidentResource/Pages/ViewIncidentVersion.php
  - app/Filament/Resources/IncidentResource/RelationManagers/IncidentActionsRelationManager.php
  - app/Filament/Resources/IncidentResource/RelationManagers/IncidentCausesRelationManager.php
  - app/Filament/Resources/IncidentResource/RelationManagers/IncidentFollowUpsRelationManager.php
  - app/Filament/Resources/IncidentResource/RelationManagers/IncidentTimelineRelationManager.php
  - app/Filament/Resources/IncidentPageResource.php
  - app/Filament/Resources/IncidentPageResource/Concerns/BelongsToIncidentHub.php
  - app/Filament/Resources/IncidentPageResource/Pages/CompareIncidentPageVersions.php
  - app/Filament/Resources/IncidentPageResource/Pages/EditIncidentPage.php
  - app/Filament/Resources/IncidentPageResource/Pages/ListIncidentPageVersions.php
  - app/Filament/Resources/IncidentPageResource/Pages/ViewIncidentPage.php
  - app/Filament/Resources/IncidentPageResource/Pages/ViewIncidentPageVersion.php
  - app/Filament/Resources/RetrospectiveResource.php
  - app/Filament/Resources/RetrospectiveResource/Pages/CompareRetrospectiveVersions.php
  - app/Filament/Resources/RetrospectiveResource/Pages/EditRetrospective.php
  - app/Filament/Resources/RetrospectiveResource/Pages/ListRetrospectiveVersions.php
  - app/Filament/Resources/RetrospectiveResource/Pages/ListRetrospectives.php
  - app/Filament/Resources/RetrospectiveResource/Pages/ViewRetrospective.php
  - app/Filament/Resources/RetrospectiveResource/Pages/ViewRetrospectiveVersion.php
  - app/Filament/Resources/KnowledgeArticleResource.php
  - app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php
  - app/Filament/Resources/KnowledgeArticleResource/Pages/EditKnowledgeArticle.php
  - app/Filament/Resources/ProjectResource/Pages/ViewProject.php
  - app/Providers/AccessServiceProvider.php
  - app/Domain/Shared/Database/MorphMap.php
  - database/migrations/2026_11_28_000100_add_incident_and_retrospective_columns_to_knowledge_articles.php
  - database/migrations/2026_11_28_000200_create_incident_entry_and_time_overview_tables.php
  - resources/js/knowledge-editor.js
  - resources/views/filament/knowledge/article-meta.blade.php
  - resources/views/filament/knowledge/incident-meta.blade.php
  - resources/views/filament/knowledge/incident-pages.blade.php
  - resources/views/filament/knowledge/retrospective-overview.blade.php
  - lang/cs/enums.php
  - lang/cs/knowledge.php
  - lang/cs/kokpit.php
findings:
  critical: 0
  warning: 4
  info: 5
  total: 9
  necessity: 1
status: issues_found
---

# Phase 21: Code Review Report

**Reviewed:** 2026-11-28
**Depth:** standard
**Files Reviewed:** 71 (the version-page subclasses of the three resources are thin wrappers and were checked for the resource binding and the Partner refusal only)
**Status:** issues_found

## Summary

The core of the phase is solid. I read all of it and found no BLOCKER.

- **Authorization:** every new model has `DeniesPartners` and an `AdminOnlyPolicy`. All four resources, the relation managers and the Livewire action bodies repeat the Admin check. Foreign row ids are refused by an incident-scoped lock query (`lockEntry`, `lockFollowUp`).
- **Gap-free numbering:** the incident number is allocated after every refusable step and inside the creating transaction, so a refused or failed save does not consume one.
- **DB invariants:** the composite `(id, kind)` foreign keys, the CHECK constraints and the partial unique indexes cover what the application promises. The sum CHECK on the time overview matches `TimeTotals`.
- **Lock order:** hub row, then entry row, then CreateTask's own locks. The advisory lock for retrospectives is taken before the row lock in both create and restore, so I found no deadlock.
- **Activity log:** it carries event names, entry types, row ids and rule keys only, never text.
- **Blade and JS:** every echo is escaped, `previewRefusal` uses `e()`, and the `statusTimers` WeakMap change in `knowledge-editor.js` is sound.

The problems are about coverage and robustness rather than correctness of the happy path.

- **Secret guard gaps:** two free-text writes in this phase skip it.
- **Raw translation key:** one string renders as a raw key on screen.
- **Restore lock:** the retrospective restore lock depends on a caller-supplied instance.
- **Necessity:** I read `necessity-review.md`. One judgment-based necessity finding is below, and no necessity finding is provable from the repo.

## Warnings

### WR-01: Missing translation key renders the raw key as the editor label

**File:** `app/Filament/Resources/IncidentResource.php:220`
**Issue:** `self::editorField('body', __('knowledge.incidents.fields.description'))` points at a key that does not exist. `lang/cs/knowledge.php` defines `incidents.fields.{occurred_at, occurred_at_helper, occurred_timezone, severity, status, affected_system, affected_system_helper}` only. The description label lives under `incidents.sections.description` (line 454). On the create and edit screens of an incident, the description editor is labelled with the literal string `knowledge.incidents.fields.description`. I confirmed the key is missing by loading the lang array. The key appears nowhere else in app, resources or tests, so no test pins it.
**Fix:**
```php
// Either add the key to lang/cs/knowledge.php under incidents.fields:
'description' => 'Popis',
// or reuse the existing one:
self::editorTabs([self::editorField('body', __('knowledge.incidents.sections.description'))]),
```
Add a test that every `__('knowledge.*')` literal used in `app/Filament/Resources/Incident*` resolves.

### WR-02: Incident `affected_system` is free text written without the secret guard

**File:** `app/Domain/Knowledge/Actions/IncidentDetails.php:52-78`, `app/Domain/Knowledge/Actions/UpdateIncidentDetails.php:55-82`, `app/Filament/Resources/IncidentResource/Pages/ViewIncident.php:672-690`
**Issue:** The project rule is that the secret guard runs before every text write. `affected_system` (up to 200 characters) is stored on create through `SaveArticle::createOfKind`. That path scans only the body, never the title and never the incident columns. It is stored on edit through `UpdateIncidentDetails`, which has no scan at all. By contrast, every text column of the entry tables goes through `IncidentEntryGuard`, including the 255-character follow-up title.

The value is shown in plain text in the list (column plus tooltip), the hub meta block and the history. A pasted token or connection string typed into this field is stored, displayed and never flagged. The model docblock justifies omitting it only from the activity log, not from the guard.
**Fix:** Run `IncidentEntryGuard::check(['affected_system' => $system], $acknowledge)` before the write in both places. In `UpdateIncidentDetails`, scan only when `isDirty('affected_system')`. In `createOfKind` for the incident kind, scan before `$kind->resolve()` so a refusal still burns no number. Reuse the Livewire acknowledgment flow of `GuardsEntrySecrets` for the details dialog. If the omission is intentional (treated like a title, D-02), record that explicitly in the plan or ADR, because it contradicts the stated rule.

### WR-03: Follow-up to task copies unscanned, editable free text into a Task that a Partner may read

**File:** `app/Domain/Knowledge/Actions/CreateTaskFromFollowUp.php:57-90`, `app/Filament/Resources/IncidentResource/RelationManagers/IncidentFollowUpsRelationManager.php:192-221`
**Issue:** The dialog prefills the task title and description from the follow-up's title and details. The Admin can edit them freely. `CreateTaskFromFollowUp::handle` then writes the task title and description with no secret scan. `createTaskAction` deliberately bypasses `changeEntry` and `runEntryGuarded`, and `CreateTask` has no guard of its own.

Two consequences:
1. New or edited text lands in `tasks` unchecked. This violates the "guard before every text write" rule.
2. A follow-up whose Ambiguous finding was acknowledged marks the hub `sensitive`. Copying it into a task drops that marker. The default project is the incident's own project, and the Action itself never refuses a client-visible project. The only mitigation is a UI callout that depends on the Admin reading it.

PD-3 accepts the copy by design, but the guard and the sensitivity are not carried over.
**Fix:** Run the title and description through `IncidentEntryGuard` inside `CreateTaskFromFollowUp` (before `CreateTask`) and wire the callouts and acknowledgment toggle into the dialog as the other managers do. Consider refusing, or requiring an explicit confirmation argument, when the hub is `sensitive` and the target project is `client_visible`, rather than leaving that to the Blade callout alone.

### WR-04: Retrospective restore takes its advisory lock from the caller's possibly partial instance

**File:** `app/Domain/Knowledge/Actions/RestoreArticle.php:39-60`
**Issue:** The decision to take the per-project advisory lock reads `$article->kind` and `$article->project_id` from the instance the caller passes, before the row is re-read:
```php
if ($article->kind === ArticleKind::Retrospective && $article->project_id !== null) {
    DB::select('select pg_advisory_xact_lock(...)', [...$article->project_id]);
}
```
Every list in this phase narrows its `select([...])`, and `ArticleScreens::restoreAction` is called with those partial records. `RetrospectiveResource` happens to select `kind` and `project_id`, so it works today. If either attribute is absent (a future list, a new caller), `kind` casts to null or `project_id` is null. The lock is then silently skipped and the "live retrospective" check races with `CreateRetrospective`. The only backstop is the partial unique index, and its violation is a raw `UniqueConstraintViolationException`. `RestoreArticle` does not translate it, so the Admin sees a 500.
**Fix:** Look the row up first with a plain query: `KnowledgeArticle::query()->onlyTrashed()->whereKey($article->getKey())->first(['id','kind','project_id'])`. Take the advisory lock from that, then re-read with `lockForUpdate()`. Also catch `UniqueConstraintViolationException` and map it to `RetrospectiveAlreadyLive`.

## Info

### IN-01: `CreateTaskFromFollowUp` validates the project before the idempotent branch

**File:** `app/Domain/Knowledge/Actions/CreateTaskFromFollowUp.php:57-72`
**Issue:** The docblock promises that a second press "gets the same task back as `alreadyLinked`". `project()` and `data()` run before the transaction. A second press from a stale tab, after the chosen project turned Done or was archived, therefore raises `project_id: project_missing` instead of returning the existing task. The idempotency guarantee holds only while the project stays selectable.
**Fix:** Take the locks and check `task_id` first, then validate `$projectId` and the data only on the create path. Alternatively, weaken the docblock.

### IN-02: `ViewRetrospective::mount` writes on a GET and skips the activity row

**File:** `app/Filament/Resources/RetrospectiveResource/Pages/ViewRetrospective.php:33-56`
**Issue:** Opening the view screen creates the time-overview row when it is missing. The write runs outside the article row lock, with no `Gate` check for `update` and no activity row. It relies on `parent::mount()` for the Admin check. It is harmless (the unique violation is caught), but a view request that mutates state is surprising and bypasses the Action path that `RefreshRetrospectiveOverview` provides.
**Fix:** Call `RefreshRetrospectiveOverview` (or a dedicated "ensure" Action that authorises, locks and logs) instead of the bare builder. Alternatively, render a "not computed yet" state and let Refresh create it.

### IN-03: Admin-facing actions do not handle an archived-in-another-tab record

**File:** `app/Filament/Resources/RetrospectiveResource.php:419-438`, `app/Filament/Resources/ProjectResource/Pages/ViewProject.php` (`retrospectiveAction`)
**Issue:**
- `refreshOverviewAction` does not catch `ModelNotFoundException`. A retrospective archived in another tab turns the Livewire call into a 404.
- `retrospectiveAction` catches `ValidationException` only. An `ArticleWriteFailed` from the save path surfaces as a 500, whereas the incident screens turn it into a "failed" notification.

**Fix:** Catch both and send a danger notification, as `GuardsEntrySecrets::changeEntry` does.

### IN-04: Sub-pages of an archived incident stay editable and restorable

**File:** `app/Domain/Knowledge/Actions/SaveArticle.php:145-160`, `app/Filament/Resources/IncidentPageResource.php`
**Issue:** PD-4 makes an archived hub read-only. `AddIncidentPage`, the entry Actions, `UpdateIncidentDetails` and `CreateTaskFromFollowUp` all refuse an archived hub. A live sub-page of an archived hub can still be edited through `SaveArticle::update`, since only the page's own archived state is checked. An archived sub-page can also be restored under an archived hub. The resource docblock says the archive is "not cascaded", so this may be intended, but it is inconsistent with the "archived hub is read-only" wording.
**Fix:** Decide explicitly. Either add a hub-archived guard for `incident_page` in `SaveArticle::update` and `RestoreArticle`, or document that pages stay independent so the next reader does not read it as a bug.

### IN-05: Empty `ALIASES` table in `RetrospectiveSections` (necessity, generality without instantiation)

**File:** `app/Domain/Knowledge/Support/RetrospectiveSections.php:49-54, 215-219`
**Category:** necessity
**Issue:** `ALIASES` holds four empty lists, yet `findHeadings` builds and searches an accepted-headings list for each key on every parse. Nothing in the repository populates it. The docblock presents it as a deliberate extension point for a future rewording, so the premise rests on judgment (Info), not on proof of lapse. The `'Europe/Prague'` literal is also repeated five times in this phase's screens (`IncidentResource.php`, `IncidentPageResource.php`, `RetrospectiveResource.php` twice, `ViewArticleVersion`) next to `IncidentTime::DEFAULT_ZONE`. That is a small duplication, not a necessity issue.
**Fix:** Keep it if the compatibility promise matters. Otherwise inline the single heading per key until a rewording actually happens. Optionally reference one display-zone constant instead of the repeated literal.

---

_Reviewed: 2026-11-28_
_Reviewer: Claude (gsd-code-reviewer)_
_Depth: standard_
