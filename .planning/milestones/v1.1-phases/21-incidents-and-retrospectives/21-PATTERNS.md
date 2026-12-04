# Phase 21: Incidents and Retrospectives - Pattern Map

**Mapped:** 2026-11-27

> **Superseded entries (note of 2026-11-28, after planning):** the plans do not create `app/Domain/Knowledge/Actions/CreateIncident.php` or `CreateIncidentPage.php`. An incident is created by `SaveArticle::createOfKind()` with `ArticleKindColumns::incident()` (plan 21-01; the number is allocated inside the save, because the incident CHECK needs it in the inserted row), and a sub-page by `AddIncidentPage` (plan 21-07). `TimeTotals::forProjectFinished` is not added (decision PD-2). The hub's embedded-manager fallback keeps four separate sections, never tabs (plan 21-11). The pattern assignments below stay valid as analogs.

**Files analyzed:** 34 (new or modified, grouped where they share one analog)
**Analogs found:** 33 / 34 (one with no real analog)

All analog paths were checked as git-tracked source. No mirror paths are used.

## File Classification

| New/Modified File | Role | Data Flow | Closest Analog | Match Quality |
|-------------------|------|-----------|----------------|---------------|
| `database/migrations/2026_11_28_*_add_incident_columns_to_knowledge_articles` | migration | CRUD (constraints) | `database/migrations/2026_11_25_000100_create_knowledge_articles_table.php` | exact |
| `database/migrations/2026_11_28_*_create_incident_*_tables` (causes, timeline, actions, follow-ups) | migration | CRUD | `database/migrations/2026_10_29_000200_link_signal_tasks_to_tasks.php` (SET NULL FK) + knowledge_articles migration (composite FK, CHECKs) | role-match |
| `database/migrations/2026_11_28_*_create_retrospective_time_overviews_table` | migration | batch (snapshot) | `create_project_billing_table.php` (uuidv7 PK rule) | role-match |
| `app/Domain/Knowledge/Enums/{IncidentSeverity,IncidentStatus,IncidentPageType,CauseState,FollowUpStatus}.php` | enum | transform | `app/Domain/Knowledge/Enums/ArticleKind.php` | exact |
| `app/Domain/Knowledge/Models/{IncidentCause,IncidentTimelineEntry,IncidentAction,IncidentFollowUp,RetrospectiveTimeOverview}.php` | model | CRUD | `app/Domain/Knowledge/Models/KnowledgeArticleVersionImage.php` (Admin-only child) / `KnowledgeArticle.php` | role-match |
| `app/Domain/Knowledge/Models/KnowledgeArticle.php` (modify: casts, logged attrs, `reference()`) | model | CRUD | itself (lines 60-72) | exact |
| `app/Domain/Knowledge/Actions/SaveArticle.php` (modify: `createOfKind`) | service/action | CRUD | itself (`create()`, lines 90-135) | exact |
| `app/Domain/Knowledge/Actions/CreateIncident.php` | action | CRUD + sequence | `SaveArticle::create` + `SequenceAllocator::next` | role-match |
| `app/Domain/Knowledge/Actions/CreateIncidentPage.php`, `UpdateIncidentDetails.php` | action | CRUD | `app/Domain/Knowledge/Actions/ArchiveArticle.php` | role-match |
| `app/Domain/Knowledge/Actions/ChangeIncident{Causes,Timeline,Actions,FollowUps}.php` | action | CRUD | `ArchiveArticle.php` (lock + explicit activity row) | role-match |
| `app/Domain/Knowledge/Actions/CreateTaskFromFollowUp.php` | action | request-response (idempotent) | `app/Domain/Tasks/Actions/CreateTask.php` + `TaskBoard::lockBoard` lock idiom | role-match |
| `app/Domain/Knowledge/Actions/CreateRetrospective.php`, `RefreshRetrospectiveOverview.php` | action | CRUD + batch | `TaskBoard.php:45` advisory lock + `ArchiveArticle.php` | role-match |
| `app/Domain/Knowledge/Actions/RestoreArticle.php` (modify: conflict guard) | action | CRUD | itself | exact |
| `app/Domain/Knowledge/Support/RetrospectiveSections.php`, `IncidentTime.php` | utility | transform | `app/Domain/Knowledge/Support/MarkdownNormaliser.php` (pure string class) | role-match |
| `app/Domain/TimeTracking/Queries/TimeTotals.php` (modify: `forProjectFinished`) | query | transform | itself (`forProject`, `aggregate`) | exact |
| `app/Filament/Resources/IncidentResource.php` (+ Pages, RelationManagers) | resource | CRUD | `app/Filament/Resources/KnowledgeArticleResource.php` | exact |
| `app/Filament/Resources/IncidentPageResource.php` (+ Pages, no index) | resource | CRUD | `KnowledgeArticleResource.php` | role-match |
| `app/Filament/Resources/RetrospectiveResource.php` (+ Pages) | resource | CRUD | `KnowledgeArticleResource.php` | role-match |
| `app/Filament/Resources/KnowledgeArticleResource/Pages/*` (modify: `static::getResource()`) | page | CRUD | themselves | exact |
| Section relation managers (causes, timeline, actions, follow-ups, sub-pages) | relation manager | CRUD | `app/Filament/Resources/ProjectResource/RelationManagers/ProjectKnowledgeRelationManager.php` | role-match |
| `app/Filament/Resources/ProjectResource/Pages/ViewProject.php` (modify: header action) | page | request-response | `ViewProject::changeStatusAction` (lines 69-110) | exact |
| `app/Providers/AccessServiceProvider.php`, `MorphMap` (modify) | config | n/a | lines 150-175 of `AccessServiceProvider.php` | exact |
| `tests/Support/{PartnerMatrix,ChannelMatrix,CanaryRegistry,ChannelProbe,PanelInventory}.php` + `tests/Isolation/CanaryRegistryTest.php` + `tests/Arch/ModelDeclarationTest.php` (modify) | test support | n/a | entries of `KnowledgeArticleVersionImage` | exact |
| `tests/Support/KnowledgeFixtures.php` (modify: `incident()`, `incidentPage()`, `retrospective()`) | test support | CRUD | `KnowledgeFixtures::article` (lines 36-70) | exact |
| `tests/Concurrency/{incident,followup-task,retrospective}-worker.php` + tests | test | event-driven (process) | `tests/Concurrency/knowledge-save-worker.php`, `KnowledgeSaveConcurrencyTest.php` | exact |
| `tests/Feature/Knowledge/*`, `tests/Unit/Knowledge/RetrospectiveSectionsTest.php`, `tests/Isolation/IncidentVisibilityTest.php` | test | request-response | existing `tests/Feature/Knowledge/*` | role-match |
| `lang/cs/knowledge.php`, `lang/cs/enums.php`, `lang/cs/kokpit.php` (modify) | config | n/a | existing keys (`article_archived`, `article_kind`) | exact |
| Hub `content()` layout with embedded relation managers | page | request-response | none in repo (vendor `HasRelationManagers.php:196-200`) | no analog |

## Pattern Assignments

### Migrations for new columns and constraints on `knowledge_articles`

**Analog:** `database/migrations/2026_11_25_000100_create_knowledge_articles_table.php`

Named CHECKs and triggers are written with `DB::statement` / `DB::unprepared` (see kind-frozen trigger at lines 100-106):
```php
DB::unprepared('CREATE TRIGGER knowledge_articles_kind_frozen BEFORE UPDATE OF kind ON knowledge_articles FOR EACH ROW EXECUTE FUNCTION kokpit_guard_knowledge_article_kind()');
```
Copy: constraint names prefixed `knowledge_articles_*`, SQL from RESEARCH Pattern 1 (kind-conditional CHECKs, `UNIQUE (id, kind)`, `knowledge_articles_one_live_retrospective` partial unique index, composite `(parent_id, parent_kind)` FK). `down()` must refuse while incident, sub-page, retrospective or child rows exist (header of `2026_11_26_000100_*`).

Child tables: copy the SET NULL FK from `2026_10_29_000200_link_signal_tasks_to_tasks.php:25` (`nullOnDelete()` on `task_id`) and add a partial unique index on `task_id WHERE task_id IS NOT NULL`. Composite kind FK `(incident_id, incident_kind) -> knowledge_articles (id, kind)` per RESEARCH Pattern 2. Snapshot table: single-column uuid PK needs `uuidv7()` default (schema rule R6, as `project_billing`); seconds columns are bigint.

### Enums (`IncidentSeverity`, `IncidentStatus`, `IncidentPageType`, `CauseState`, `FollowUpStatus`)

**Analog:** `app/Domain/Knowledge/Enums/ArticleKind.php`. Read it before writing: string-backed lowercase values (`sev1`..`sev4`), `getLabel()` from `lang/cs/enums.php` (`article_kind` labels at enums.php:321-326). `IncidentPageType` must expose one sort order used both for the hub `CASE` ordering (bind only enum values) and the group order.

### Models (five new, Admin only)

**Analog:** `KnowledgeArticle.php` lines 60-72 (class header) and `KnowledgeArticleVersionImage.php`.
```php
final class KnowledgeArticle extends KokpitModel implements PartnerIsolated
{
    use DeniesPartners, LogsAllowlistedActivity, SoftDeletes;
```
Child models: `extends KokpitModel implements PartnerIsolated`, `use DeniesPartners` only (no `LogsAllowlistedActivity`, per RESEARCH Pattern 2 and A9), no `$fillable`, writes by `forceFill`. `KnowledgeArticle` modifications: add `incident_number`, `occurred_at`, `occurred_timezone`, `severity`, `incident_status`, `page_type` to `#[LoggedAttributes([...])]` (currently `kind, folder_id, client_id, project_id, client_visible, sensitive, version_no`); never `affected_system`, titles or body.

### `SaveArticle::createOfKind` (modify)

**Analog:** `app/Domain/Knowledge/Actions/SaveArticle.php:95-135`
```php
public function create(User $actor, ArticleInput $input, bool $acknowledge = false): SaveResult
{
    Gate::forUser($actor)->authorize('create', KnowledgeArticle::class);

    return $this->inTransaction(function () use ($actor, $input, $acknowledge): SaveResult {
        $classification = $input->classification;
        // ... assertClassificationTargets, normalise, acknowledgedRules, images->lockReferenced
        $article = new KnowledgeArticle;
        $article->forceFill([
            'kind' => ArticleKind::General,   // <- the line to parameterise
            'title' => $input->title,
            'body_md' => $body,
            'sensitive' => $input->sensitive || $rules !== [],
            'version_no' => 1,
            'edited_at' => now(),
            ...($classification === null ? [] : $this->classificationColumns($classification)),
        ])->save();
        // tags sync, writeVersion, images->bindAndIndex, writeAcknowledgment
```
Keep `create()` as a delegate. `$extraColumns` is built only from typed value objects by the new Actions. Only `SaveArticle` and `RedactVersion` may write `body_md`/`version_no`/`redaction_no` (arch test `tests/Arch/KnowledgeSeamTest.php:30-34`, key scan lines 244-263), so child columns are named `text`, `title`, `details`.

### `CreateIncident` (action, CRUD + sequence)

**Analogs:** `SaveArticle::create` above plus `app/Domain/Shared/Sequences/SequenceAllocator.php:41-68`
```php
if (DB::transactionLevel() === 0) {
    throw new LogicException('SequenceAllocator::next() must run inside the caller\'s transaction.');
}
```
Order inside one `DB::transaction`: `SaveArticle::createOfKind` first (everything that can refuse), then `SequenceAllocator::next('incident:all')` (key matches `KEY_PATTERN`), then `forceFill` metadata and number. Format `INC-%04d` via a `reference()` accessor on the model.

### Row Actions (`ChangeIncident*`, `UpdateIncidentDetails`, `CreateIncidentPage`)

**Analog:** `app/Domain/Knowledge/Actions/ArchiveArticle.php` (all of lines 28-60)
```php
Gate::forUser($actor)->authorize('delete', $article);

DB::transaction(function () use ($actor, $article): void {
    $locked = KnowledgeArticle::query()->whereKey($article->getKey())->lockForUpdate()->firstOrFail();
    $locked->delete();
    activity()
        ->useLog($locked->getMorphClass())
        ->performedOn($locked)
        ->causedBy($actor)
        ->event('article_archived')
        ->log('article_archived');
});
```
Copy: authorise through the Gate on the hub, lock the hub with `lockForUpdate()` restricted to `kind = incident` (archived hub is a `ModelNotFoundException`), re-read the child row by `incident_id` (IDOR guard, Pitfall 10), one explicit content-free activity row with `withProperties(['entry' => ..., 'entry_id' => ...])`. Never use a `'reason'` key (arch rule, KnowledgeSeamTest.php:330-370). Event labels go in `lang/cs/kokpit.php` beside `'article_archived'` (line 449). Secret scan of row text: RESEARCH Open Question 1 is undecided; planner must surface it before this task.

### `CreateTaskFromFollowUp` (idempotent one-press)

**Analogs:** `app/Domain/Tasks/Actions/CreateTask.php` (safe inside a caller transaction; takes the board advisory lock, then project row, then counter) and the lock idiom in `app/Domain/Tasks/Board/TaskBoard.php:40-46`.
```php
DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [self::LOCK_KEY]);
```
Copy: transaction, `IncidentFollowUp::query()->whereKey(...)->lockForUpdate()->firstOrFail()`, return the existing link when `task_id` is set, else `app(CreateTask::class)->handle($actor, $project, [...])` then `forceFill(['task_id' => ...])`. Lock order: follow-up row first, then CreateTask's own order. Description must be escaped then wrapped in `<p>` and passed through `TaskInput::description`; due date as `Y-m-d`. Prefill rule (Pitfall 3): no incident title, number, body or hub link in the task text.

### `CreateRetrospective` (get-or-create under concurrency)

**Analog:** `TaskBoard.php:45` advisory lock, with a per-project key `retrospective:<project uuid>`; do not `FOR UPDATE` the project row. Inside the lock: query the live retrospective (default scope excludes archived), return it as "opened", else `SaveArticle::createOfKind(Retrospective, composed empty body)` then write the overview. The partial unique index is the backstop. `RestoreArticle` must map the 23505 on `knowledge_articles_one_live_retrospective` to a Czech refusal (existing code at `RestoreArticle.php:37-41` has no handling).

### `RetrospectiveSections` and `IncidentTime` (pure utilities)

**Analog:** `app/Domain/Knowledge/Support/MarkdownNormaliser.php` (framework-free string class, never writes `body_md`). Fixed headings are constants, not translated strings. Verify result with the same CommonMark parser (four level-2 headings). `IncidentTime`: one presenter showing the instant in the incident zone with the zone name; validate identifiers against `DateTimeZone::listIdentifiers()`.

### `TimeTotals::forProjectFinished` (modify)

**Analog:** `app/Domain/TimeTracking/Queries/TimeTotals.php` `forProject` (about lines 57-65) and private `aggregate` (about line 160). Add the sibling method from RESEARCH "Finished-only totals" (`whereNotNull('time_entries.ended_at')`), reuse `aggregate()` so the four sums and the worked = billed + unbilled + non-billable invariant stay in one place. No money values.

### `IncidentResource`, `IncidentPageResource`, `RetrospectiveResource`

**Analog:** `app/Filament/Resources/KnowledgeArticleResource.php`

Header and attributes (lines 1-60, class uses): `#[AccessRule(Audience::AdminOnly, ...)]`, `use EnforcesResourceAccessRule, InKnowledgeGroup;`. Query scoping (lines 118-135):
```php
public static function getEloquentQuery(): Builder
{
    return parent::getEloquentQuery()
        ->withoutGlobalScopes([SoftDeletingScope::class])
        ->where('kind', ArticleKind::General->value);
}
public static function getRecordRouteBindingEloquentQuery(): Builder  // same filter, so another kind answers 404
```
Swap the kind per resource. `IncidentPageResource` registers `view`, `edit`, `versions`, `compare`, `version` only (no `index`, so `HasNavigation` yields no nav item). Navigation order: `InKnowledgeGroup` plus `getNavigationSort()` 10/20/30. Move the editor `extraAttributes` array and static helpers (`editAction`, `archiveAction`, `restoreAction`, `previewHtml`) into a shared concern; `KnowledgeArticleResource` keeps its public static API.

### Existing article pages (modify)

**Analog:** the seven pages under `app/Filament/Resources/KnowledgeArticleResource/Pages/` plus `Concerns/ManagesVersionActions.php`. Replace `KnowledgeArticleResource::` with `static::getResource()::`, drop `final`, add hooks. Existing knowledge feature tests are the regression guard. Reuse `GuardsSecrets`, `HandlesImageUploads`, `RefusesFailedSaves` (Concerns dir) and `app/Filament/Concerns/RethrowsDomainValidation.php` on the new create/edit pages. Retrospective edit page overrides the body source in `GuardsSecrets::saveAnyway()` (line ~140-150 reads `$this->data['body']`) to the composed body.

### Section relation managers

**Analog:** `app/Filament/Resources/ProjectResource/RelationManagers/ProjectKnowledgeRelationManager.php`
```php
#[AccessRule(Audience::AdminOnly, reason: '...')]
final class ProjectKnowledgeRelationManager extends RelationManager
{
    use EnforcesRelationManagerAccessRule;
    protected static string $relationship = 'knowledgeArticles';
    public static function getTitle(Model $ownerRecord, string $pageClass): string { return __('knowledge.links.tab.title'); }
    public function table(Table $table): Table
    {
        return $table->recordTitleAttribute('title')
            ->modifyQueryUsing(static function (Builder $query, HasTable $livewire, bool $isResolvingRecord): Builder {
                $query->withoutGlobalScopes([SoftDeletingScope::class])
                    ->where('knowledge_articles.kind', ArticleKind::General->value) ...
```
Copy the attribute, trait, title method and explicit kind filter. Difference: the new managers need header `CreateAction`, `EditAction`, `DeleteAction` whose `->using()` calls the row Actions (never Eloquent). The sub-page manager lists `kind = incident_page` with `groups()` ordered by the enum order. Every new list filters its own kind explicitly (no global scope).

### Project header action (`ViewProject`)

**Analog:** `app/Filament/Resources/ProjectResource/Pages/ViewProject.php:69-110`
```php
return Action::make('changeStatus')
    ->label(__('kokpit.tasks.actions.change_status'))
    ->visible(function (): bool { $project = $this->getRecord(); return $project instanceof Project && ProjectResource::canEdit($project) && ! $project->trashed(); })
    ->action(function (array $data, Action $action): void {
        $project = $this->getRecord();
        abort_unless(ProjectResource::canAccess() && ProjectResource::canEdit($project) && ! $project->trashed(), 403);
```
Register in `getHeaderActions()` (line 29). Body re-checks `RetrospectiveResource::canAccess()` (public `/livewire/update`); label switches between "create" and "open retrospective" depending on a live one existing; redirect to its view page.

### Policy and morph registration

**Analog:** `app/Providers/AccessServiceProvider.php:150-175`
```php
Gate::policy(KnowledgeArticleImage::class, AdminOnlyPolicy::class);
Gate::policy(KnowledgeArticleVersionImage::class, AdminOnlyPolicy::class);
```
Add the five new models with the same call and a comment naming Phase 21. `MorphMap` (alias near line 109), and the test-support entries listed in the Declaration Ripple table below.

### Fixtures and concurrency tests

**Analog:** `tests/Support/KnowledgeFixtures.php:36-70` (`article()`: `runAsSystem`, `forceFill`, version rows via `Canary::admin()`). Add `incident()`, `incidentPage()`, `retrospective()` that satisfy the new CHECKs and write the v1 version row.

**Analog:** `tests/Concurrency/knowledge-save-worker.php` header contract: boots the app, signs in the Admin, waits for the shared start barrier, prints one JSON line (label, counts, exception classes only), refuses to run unless the database name ends in `_test`. Copy for the three new workers. Cleanup discipline from `KnowledgeSaveConcurrencyTest.php` (version table triggers: disable in one transaction, delete own rows, re-enable, assert none disabled). No `RefreshDatabase` wrapper.

## Shared Patterns

### Admin-only enforcement (every new model, resource, relation manager)
**Source:** `AccessServiceProvider.php:158-171` (policy), `KnowledgeArticle` (`DeniesPartners`, `PartnerIsolated`), `ProjectKnowledgeRelationManager.php` (`#[AccessRule(Audience::AdminOnly, reason: ...)]` + `EnforcesRelationManagerAccessRule`), `EnforcesResourceAccessRule` on resources.
**Apply to:** all new files in `app/Filament` and `app/Domain/Knowledge/Models`. Action bodies re-check access because `/livewire/update` is public.

### Content-free activity logging
**Source:** `ArchiveArticle.php:41-47`. **Apply to:** all row Actions, `CreateTaskFromFollowUp` (`follow_up_task_created`), `RefreshRetrospectiveOverview` (`retrospective_overview_refreshed`). Properties carry ids and enum values only.

### Transaction and locking idioms
**Source:** `ArchiveArticle.php` (`lockForUpdate()` through the scoped query), `TaskBoard.php:45` (advisory xact lock), `SequenceAllocator.php:41-47` (must run in the caller's transaction). **Apply to:** `CreateIncident`, `CreateRetrospective`, `CreateTaskFromFollowUp`, row Actions.

### Single write seam for the body
**Source:** `SaveArticle.php` plus `tests/Arch/KnowledgeSeamTest.php:30-34,244-263`. **Apply to:** incident hub, sub-pages, retrospectives (including the composed four-section body).

### Explicit kind filter on every list
**Source:** `KnowledgeArticleResource.php:124`, `ProjectKnowledgeRelationManager.php` (`where('knowledge_articles.kind', ...)`), `FolderTree.php:77`. **Apply to:** new resources and relation managers. Add one test that creates a row of every kind and asserts each list, both Knowledge tabs and the folder tree show only their own.

### Declaration ripple (same PR as the code)
| Item | Where (verified entries for `KnowledgeArticleVersionImage`) |
|------|------|
| 5 new models | `AccessServiceProvider.php:171`, `MorphMap:109`, `tests/Support/PartnerMatrix.php:528` (`adminOnlyModels()`), `ChannelMatrix.php:188`, `CanaryRegistry.php:170/658`, `tests/Isolation/CanaryRegistryTest.php:141`, `tests/Arch/ModelDeclarationTest.php:92` |
| 3 resources + 5 relation managers | `PartnerMatrix::panelClasses()`, `ChannelProbe::walkResourceMap` (line ~1159) and `walkUrl` `version` rule (lines 975-979), `PanelInventory::requestUrl` (lines 159-165, `getUrl('index')` breaks for the no-index resource) |
| Czech copy | `lang/cs/knowledge.php`, `lang/cs/enums.php`, `lang/cs/kokpit.php`, pinned in `KnowledgeLangTest` |

## No Analog Found

| File | Role | Data Flow | Reason |
|------|------|-----------|--------|
| Hub `ViewIncident::content()` embedding four to five relation managers as sections | page | request-response | No page in the repo overrides `content()` to stack relation managers. Use vendor `ViewRecord::content()` (`vendor/filament/filament/src/Resources/Pages/ViewRecord.php:219-235`) and `HasRelationManagers.php:196-200,229-231` (`Livewire::make($manager, [...])`). Unproven with five managers (assumption A3); spike first, fallback is default tabs. |

Also unproven by analog: four `MarkdownEditor` fields on one screen (`resources/js/knowledge-editor.js`, shared `doneTimer`; assumption A4) and nested/no-index resource route naming (A2). Both need a Wave 1 spike.

## Metadata

**Analog search scope:** `app/Domain/Knowledge`, `app/Domain/Shared`, `app/Domain/Tasks`, `app/Domain/TimeTracking`, `app/Filament/{Resources,Concerns,RelationManagers}`, `app/Providers`, `database/migrations`, `tests/Support`, `tests/Concurrency`, `tests/Arch`
**Files scanned:** about 25 read in part or full, plus a tracked-file listing check
**Pattern extraction date:** 2026-11-27
