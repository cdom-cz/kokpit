# Phase 23: Client Sharing and AI Export - Pattern Map

**Mapped:** 2026-11-29
**Files analyzed:** 18 new/modified source files (plus test-support files)
**Analogs found:** 18 / 18 (export class is a role-match only)

All analog paths below were read in this session and are git-tracked source.

## File Classification

| New/Modified File | Role | Data Flow | Closest Analog | Match Quality |
|-------------------|------|-----------|----------------|---------------|
| `app/Domain/Knowledge/Models/KnowledgeArticle.php` (modify: drop `DeniesPartners`, add `constrainForPartner`, `saving` withdrawal hook) | model | request-response | `app/Domain/Projects/Models/Project.php` L95-115 + `app/Domain/Tasks/Models/Task.php` L120-131 | exact |
| `app/Domain/Knowledge/Models/KnowledgeArticleImage.php` (modify: drop `DeniesPartners`, scope follows article) | model | request-response | `app/Domain/Tasks/Models/Task.php` L120-131 (`whereIn` over scoped parent) | exact |
| `app/Domain/Knowledge/Policies/KnowledgeArticlePolicy.php` (new) | policy | request-response | `app/Domain/Tasks/Policies/TaskPolicy.php` | exact |
| `app/Domain/Knowledge/Policies/KnowledgeArticleImagePolicy.php` (new) | policy | request-response | `app/Domain/Tasks/Policies/TaskPolicy.php` | role-match |
| `app/Providers/AccessServiceProvider.php` (modify L165, L175) | config | n/a | same file, existing `Gate::policy(...)` lines | exact |
| `app/Domain/Knowledge/Actions/ShareArticle.php`, `StopSharingArticle.php` (new) | service (Action) | CRUD, locked row | `app/Domain/Knowledge/Actions/ArchiveArticle.php` | exact |
| `app/Domain/Knowledge/Actions/SaveArticle.php`, `SaveResult.php` (modify: withdrawal reason) | service | CRUD | same files | exact |
| `app/Domain/Knowledge/Exceptions/SharingNotAllowed.php`, `SensitiveArticleNotExportable.php` (new) | exception | n/a | `app/Domain/Knowledge/Exceptions/SecretGuardRefused.php` | role-match |
| `app/Domain/Knowledge/Export/ArticleMarkdownExport.php` (new) | service | transform | `RichTextMarkdown::document` (used by `ViewTask`) + `ArchiveArticle` for Gate usage | role-match |
| `app/Filament/Partner/Resources/PartnerKnowledgeResource.php` + `Pages/ListPartnerKnowledge`, `ViewPartnerKnowledge` (new) | component (resource) | request-response read | `app/Filament/Partner/Resources/PartnerProjectResource.php` (+ its Pages) | exact |
| `app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php` (modify: add share, stop-sharing, copy-for-AI actions; add `client_visible` to list select) | component | request-response | same file `archiveAction()` L418-439; `ViewTask::copyMarkdownAction` L371-414 | exact |
| `ViewKnowledgeArticle.php`, `ViewIncident.php`, `ViewRetrospective.php` (modify header actions) | component | request-response | `ViewKnowledgeArticle::getHeaderActions` | exact |
| `app/Http/Controllers/KnowledgeAttachmentController.php` (modify L60-77) | controller | file-I/O streaming | same file | exact |
| `resources/views/filament/knowledge/partner-meta.blade.php` (new) | view | request-response | existing `resources/views/filament/knowledge/*.blade.php` (`{{ }}` only, Arch-tested) | role-match |
| `lang/cs/knowledge.php` (modify) | config | n/a | same file | exact |
| `tests/Support/PartnerMatrix.php`, `Canary`/`CanaryRegistry`, `KnowledgeFixtures` (modify) | test support | n/a | same files | exact |
| Tests: Isolation/Audit/Feature updates listed in RESEARCH Pitfall 1 | test | n/a | same files | exact |
| `composer.json` (move `symfony/yaml` to `require`) | config | n/a | n/a | n/a |

## Pattern Assignments

### `KnowledgeArticle.php` and `KnowledgeArticleImage.php` (model, scope)

**Analog:** `app/Domain/Projects/Models/Project.php` L95-115 (client-bound scope) and `app/Domain/Tasks/Models/Task.php` L120-131 (scope via scoped parent).

Currently both models `use DeniesPartners` (KnowledgeArticle L103 `use DeniesPartners, LogsAllowlistedActivity, SoftDeletes;`, KnowledgeArticleImage L45). `DeniesPartners` itself `use IsolatesPartners` and returns `whereRaw('1 = 0')`. Replace it with `IsolatesPartners` plus an own `constrainForPartner` (keep `implements PartnerIsolated`), and delete the import at L15 / L8.

**Client-bound scope to copy** (Project.php L103-115):
```php
public function constrainForPartner(Builder $query, string $clientId): void
{
    $table = $this->getTable();

    $query
        ->where("{$table}.client_id", $clientId)
        ->where("{$table}.client_visible", true)
        ->whereExists(static fn ($sub) => $sub->selectRaw('1')
            ->from('clients')
            ->whereColumn('clients.id', "{$table}.client_id")
            ->whereNull('clients.deleted_at'));
}
```
Add for the article: `kind = general`, `sensitive = false`, `whereNull("{$table}.deleted_at")` (the image controller uses `withTrashed()`), and the project rule.

**Project rule and image scope via scoped parent** (Task.php L128-131):
```php
public function constrainForPartner(Builder $query, string $clientId): void
{
    $query->whereIn($this->qualifyColumn('project_id'), Project::query()->select('projects.id'));
}
```
Article: `where(fn ($q) => $q->whereNull('knowledge_articles.project_id')->orWhereIn('knowledge_articles.project_id', Project::query()->select('projects.id')))`.
Image: `$query->whereIn($this->qualifyColumn('article_id'), KnowledgeArticle::query()->select('knowledge_articles.id'));`

**Withdrawal hook:** `saving` listener only when `$this->exists && $this->getOriginal('client_visible')`; set `client_visible=false` when `sensitive` is true or `client_id` is dirty. `client_visible` is already in `#[LoggedAttributes]` (L86-100) so the activity row is automatic. No kind branch (kind frozen by trigger, RESEARCH Pitfall 5).

---

### `KnowledgeArticlePolicy.php` / `KnowledgeArticleImagePolicy.php` (policy, request-response)

**Analog:** `app/Domain/Tasks/Policies/TaskPolicy.php` (extends `KokpitPolicy`, Admin passes in `before()`, `viewAny` true, `view` re-asks ownership, other abilities inherit false).

```php
final class TaskPolicy extends KokpitPolicy
{
    public function viewAny(User $user): bool { return true; }

    public function view(User $user, Model $record): bool
    {
        return $this->ownsProjectOf($user, $record);
    }
```
Article `view`: `$record instanceof KnowledgeArticle && $user->client_id !== null && $record->client_id === $user->client_id && KnowledgeArticle::query()->whereKey($record->getKey())->exists()` (scope decides; Livewire rehydration skips scopes). Add explicit `share` and `export` returning false (Admin via `before()`). Imports: `App\Domain\Shared\Auth\KokpitPolicy`, `Illuminate\Database\Eloquent\Model`, `App\Domain\Identity\Models\User`.

**Registration** (AccessServiceProvider.php L165 and L175): replace
`Gate::policy(KnowledgeArticle::class, AdminOnlyPolicy::class);` and `Gate::policy(KnowledgeArticleImage::class, AdminOnlyPolicy::class);` with the new policies and reword the two comments ("until Phase 23"). Versions, folders, redactions, version images stay `AdminOnlyPolicy`.

---

### `ShareArticle.php` / `StopSharingArticle.php` (Action, locked-row CRUD)

**Analog:** `app/Domain/Knowledge/Actions/ArchiveArticle.php` (whole file, 50 lines).

```php
final class ArchiveArticle
{
    public function handle(User $actor, KnowledgeArticle $article): KnowledgeArticle
    {
        Gate::forUser($actor)->authorize('delete', $article);

        DB::transaction(function () use ($actor, $article): void {
            // The scoped query: an archived article is a ModelNotFoundException.
            $locked = KnowledgeArticle::query()->whereKey($article->getKey())->lockForUpdate()->firstOrFail();
            $locked->delete();
            activity()->useLog(...)->event('article_archived')->log('article_archived');
        });

        $article->refresh();
        return $article;
    }
}
```
Differences: authorise `share`; recheck `kind === General && client_id !== null && ! sensitive` on the locked row and throw `SharingNotAllowed`; `forceFill(['client_visible' => true])->save()`; no manual `activity()` call (the model logs `client_visible`). Expose a static `canBeShared(KnowledgeArticle): bool` used by the Filament `visible()` closure. Docblock style: explain ability, lock, and what is not touched (`version_no`, `edited_at`).

**SaveArticle/SaveResult:** `SaveResult` is `final readonly` with `outcome`, `article`, `markedSensitive` (L13-19); add `?SharingWithdrawal $withdrawn = null`. In `SaveArticle::update()` capture `$wasShared = $locked->client_visible` on the locked row, and compare after the write (four write branches, ~L206-241).

---

### `ArticleMarkdownExport.php` (service, transform)

**Analog (partial):** `ViewTask::copyMarkdownAction` consumes `RichTextMarkdown::document($task->title, $task->description)`; `ArchiveArticle` for `Gate::forUser($actor)->authorize(...)` shape. No YAML front-matter composer exists; use RESEARCH Pattern 4 (`Yaml::dump($meta, 2, 2)`, `"---\n".$front."---\n\n".$body_md`). Folder path: `App\Domain\Knowledge\Queries\FolderTree::node($id)['path']` (see `FolderTree.php` L139-144). Exception: model on `app/Domain/Knowledge/Exceptions/SecretGuardRefused.php`.

---

### `PartnerKnowledgeResource.php` (+ List/View pages)

**Analog:** `app/Filament/Partner/Resources/PartnerProjectResource.php` (exact), plus `PartnerInvoiceResource` (sort 30).

**Imports / attribute / access pattern** (L5-57):
```php
#[AccessRule(Audience::PartnerAllowed, reason: '...')]
final class PartnerProjectResource extends Resource
{
    use EnforcesResourceAccessRule;

    protected static ?string $model = Project::class;
    protected static ?string $slug = 'my-projects';
    protected static bool $isGloballySearchable = false;
    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        return AccessRules::allows(self::class)
            && parent::canAccess()
            && app(PartnerContext::class)->partnerClientId() !== null;
    }
```
Use slug `my-knowledge`, sort 40, pages `index` and `view` only, no relation managers. Table: copy `KnowledgeArticleResource::table()` `modifyQueryUsing` with `$isResolvingRecord` and explicit `select([...])` (never `body_md`), `CzechCollation::orderBy`, `AccentInsensitiveSearch::where` for the title filter, `#[Url]` override of `$tableFilters`. Detail: `ViewRecord` with `View`/`Section` infolist components, override `mutateFormDataBeforeFill()` to `[]`; render via `KnowledgeMarkdown` and `{{ }}` only (Arch test on `resources/views/filament/knowledge/*.blade.php`).

---

### `ArticleScreens.php` actions (share, stop sharing, copy for AI)

**Analog 1 (confirm action):** `ArticleScreens::archiveAction()` L418-439:
```php
return Action::make('archive')
    ->label(__('knowledge.actions.archive'))
    ->icon(Heroicon::OutlinedArchiveBox)->color('gray')
    ->requiresConfirmation()
    ->modalHeading(...)->modalDescription(...)->modalSubmitActionLabel(...)
    ->successNotificationTitle(__('knowledge.notifications.archived'))
    ->visible(static fn (Model $record): bool => $record instanceof KnowledgeArticle && ! $record->trashed())
    ->action(static function (Model $record, Action $action): void {
        assert($record instanceof KnowledgeArticle);
        app(ArchiveArticle::class)->handle(static::actor(), $record);
        $action->success();
    });
```
`public static` methods, `static::actor()`, never name `KnowledgeArticleResource` in reusable pages (use `static::getResource()`).

**Analog 2 (copy modal):** `app/Filament/Resources/TaskResource/Pages/ViewTask.php` L371-414: `modalSubmitAction(false)`, `modalWidth(Width::ThreeExtraLarge)`, `fillForm(fn () => ['markdown' => ...])` with `abort_unless(Resource::canAccess(), 403)`, read-only `Textarea::make('markdown')->readOnly()->dehydrated(false)->rows(16)`, nested `Actions::make([Action::make('copyMarkdownToClipboard')->alpineClickHandler('navigator.clipboard?.writeText($wire.mountedActions[0].data.markdown).then(() => new FilamentNotification().title('.json_encode(__(...), JSON_THROW_ON_ERROR | JSON_HEX_APOS | JSON_HEX_QUOT).').success().send())')])`. Additions: `->disabled(fn (Model $record) => $record->sensitive)` with tooltip; catch `SensitiveArticleNotExportable` in `fillForm`, notify, throw `Filament\Support\Exceptions\Halt`.

**Header insertion:** `ViewKnowledgeArticle::getHeaderActions()` (L38-46) returns `[editAction(...)->color('primary'), archiveAction(), restoreAction()]`; insert share/stop-sharing/copy after edit. `ViewIncident` (~L115-121) uses `array_splice` at index 1; `ViewRetrospective` (~L63-71) overrides the whole list.

---

### `KnowledgeAttachmentController.php` (controller, streaming)

**Analog:** itself, L63-77. Keep order of checks; change:
```php
abort_unless($user !== null && Gate::forUser($user)->allows('viewAny', KnowledgeArticleImage::class), 403);   // keep: no role/no client only
...
$image = KnowledgeArticleImage::query()->whereKey(Str::lower($attachment))->first();   // now scoped for Partner
...
$article = KnowledgeArticle::query()->withTrashed()->whereKey($image->article_id)->first();
abort_if($article === null, 404);
Gate::forUser($user)->authorize('view', $article);   // change to abort_unless(Gate::forUser($user)->allows('view', $article), 404)
```
Headers/ETag/streaming block unchanged.

## Shared Patterns

### Partner scope = single source
**Source:** `Project::constrainForPartner`, `Task::constrainForPartner`. Qualify every column with the table name; reuse `Project::query()->select('projects.id')` inside `whereIn`. **Apply to:** article scope, image scope, policy `view`, list/detail resource, image controller.

### Fail-closed Partner declarations
**Source:** `tests/Support/PartnerMatrix.php` (`partnerAbilities()`, `adminOnlyModels()`, `RECORD_ABILITIES`). Move `KnowledgeArticle` and `KnowledgeArticleImage` out of `adminOnlyModels()`; add `share` and `export` to `RECORD_ABILITIES` (false for Partner); add `PartnerKnowledgeResource` rows (see RESEARCH "Matrix declarations"). Every new resource/page/Livewire component carries `#[AccessRule]`.

### Activity log is metadata only
**Source:** `LogsAllowlistedActivity` + `#[LoggedAttributes]` on `KnowledgeArticle`. No titles/bodies, no manual duplicate row for `client_visible`.

### Writes via `forceFill`, nothing mass assignable
**Source:** `ArchiveArticle`, `SaveArticle`. Add a reviewed-writers Arch rule for `client_visible` next to `KNOWLEDGE_SEAM_WRITERS` in `tests/Arch/KnowledgeSeamTest.php`.

### Query hygiene
`tests/Arch/QueryEscapeHatchTest.php` allowlist is empty: no `DB::table()` or bare `withoutGlobalScopes()` in new code.

### Fictional data
Extend `Tests\Support\KnowledgeFixtures` and the Partner audit canaries (`Canary`, `CanaryRegistry`) with the D-19 states. Use `example.com` and runtime-assembled fakes.

## No Analog Found

| File | Role | Data Flow | Reason |
|------|------|-----------|--------|
| `resources/views/errors/500.blade.php`, `503.blade.php` (UI-SPEC Partner 5xx state) | view | request-response | `resources/views/errors/` does not exist; app-wide change, follow RESEARCH Pitfall 11 |
| YAML front-matter composition in `ArticleMarkdownExport` | service | transform | No existing YAML export; use `symfony/yaml` per RESEARCH Pattern 4 |
| `#[Url]` bound table filter on `ListPartnerKnowledge` | component | request-response | No existing list binds `$tableFilters` to the URL; see RESEARCH Pitfall 10 |

## Notes for the planner

- The kind-change withdrawal cause of D-04 has no code path (kind frozen by DB trigger); plan only Sensitive and ClientChanged.
- `symfony/yaml` must move from `require-dev` to `require`.
- Exporter authorisation is a policy ability (`export`), not `#[AccessRule]` on a domain class.
- Existing tests that encode the deny-all seam must change in the same plan (RESEARCH Pitfall 1 list).

## Metadata

**Analog search scope:** `app/Domain/{Projects,Tasks,Knowledge,Shared}`, `app/Filament/{Partner,Resources}`, `app/Http/Controllers`, `app/Providers`
**Files scanned:** ~12 read in full or by range
**Pattern extraction date:** 2026-11-29
