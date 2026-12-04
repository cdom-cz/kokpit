# Phase 22: Knowledge Search - Pattern Map

**Mapped:** 2026-11-28
**Files analyzed:** 19 (new and modified)
**Analogs found:** 17 / 19

All analog paths below were checked as git-tracked source. Fictional data only.

## File Classification

| New/Modified File | Role | Data Flow | Closest Analog | Match Quality |
|---|---|---|---|---|
| `database/migrations/2026_12_..._add_knowledge_search.php` | migration | batch (DDL) | `database/migrations/2026_10_30_000100_add_accent_insensitive_search.php` + `2026_10_10_000200_add_project_key_freeze_trigger.php` | exact (index/function) + role-match (trigger) |
| `app/Domain/Knowledge/Queries/KnowledgeSearch.php` | query class | request-response (read) | `app/Domain/Shared/Database/AccentInsensitiveSearch.php` + `ListKnowledgeArticles` table query | role-match |
| `app/Domain/Knowledge/Queries/SearchQuery.php` | utility (parser, readonly value) | transform | `app/Domain/Reports/ReportFilters.php` | role-match |
| `app/Domain/Knowledge/Queries/SearchFilters.php` | utility (validated filters) | transform | `app/Domain/Reports/ReportFilters.php` | exact |
| `app/Domain/Knowledge/Queries/SearchHit.php` | DTO | transform | `app/Domain/Reports/ReportFilters.php` (final readonly class) | partial |
| `app/Domain/Knowledge/Support/SearchSnippet.php` | utility (escape then mark) | transform | `app/Domain/Knowledge/Support/CodeBlockRenderer.php` and `LinkAndImagePolicy.php` (Support style) | partial; no escape-then-mark analog |
| `app/Filament/Pages/KnowledgeSearchPage.php` | page (Filament + Livewire) | request-response | `app/Filament/Pages/TimeReportPage.php` | exact |
| `resources/views/filament/pages/knowledge-search.blade.php` | view | request-response | `resources/views/filament/pages/time-report.blade.php` | role-match |
| `resources/css/kokpit-search.css` (optional) | config (asset) | n/a | `resources/css/kokpit-diff.css` registered in `KnowledgeServiceProvider::boot()` | exact |
| `app/Providers/KnowledgeServiceProvider.php` (modify) | provider | n/a | itself, lines 36-42 | exact |
| `lang/cs/knowledge.php` (modify, new `search` group) | config (i18n) | n/a | existing `knowledge.*` keys | exact |
| `tests/Support/PartnerMatrix.php` (modify) | test support | n/a | the "Admin pages" block, `TimeReportPage` row | exact |
| `tests/Support/ChannelProbe.php` (modify, optional) | test support | n/a | line 1355 `Livewire::test(TimeReportPage::class)->assertForbidden()` | exact |
| `tests/Feature/Knowledge/KnowledgeNavigationTest.php` (modify) | test | n/a | lines 94-97 | exact |
| `tests/Feature/Search/AccentInsensitiveSearchTest.php` (modify) | test | n/a | `accSearchIndexNames()` and rollback test | exact |
| `tests/Feature/Schema/KnowledgeSearchSchemaTest.php` | test (schema) | n/a | `tests/Feature/Schema/KnowledgeTablesTest.php` + EXPLAIN pattern in `AccentInsensitiveSearchTest.php` | role-match |
| `tests/Feature/Knowledge/KnowledgeSearch{Query,Snippet,Page}Test.php` | test | request-response | `tests/Feature/Reports/TimeReportTest.php`, `ReportFiltersTest.php`, `KnowledgeHostileCorpus` | role-match |
| `tests/Isolation/KnowledgeSearchVisibilityTest.php` | test (isolation) | request-response | `tests/Isolation/KnowledgeScreensTest.php`, `KnowledgeVisibilityTest.php` | exact |
| `tests/Arch/*` (global-search pin already exists) | test | n/a | `tests/Arch/KnowledgeSeamTest.php:754` | already covers |

## Pattern Assignments

### `app/Filament/Pages/KnowledgeSearchPage.php` (page, request-response)

**Analog:** `app/Filament/Pages/TimeReportPage.php`

**Imports and access rule** (lines 17-33, 52-62): `AccessRule`, `Audience`, `EnforcesPageAccessRule`, `Page`, `Heroicon`, `Livewire\Attributes\Url`.
```php
#[AccessRule(Audience::AdminOnly, reason: 'The time report shows measured time, rates and amounts, which are closed to Partners.')]
class TimeReportPage extends Page
{
    use EnforcesPageAccessRule;

    protected static ?string $slug = 'time-report';
    protected static ?int $navigationSort = 42;
    protected string $view = 'filament.pages.time-report';
```
Adapt: slug `knowledge-search`, `$navigationSort = 40`, view `filament.pages.knowledge-search`, reason mentions internal knowledge. Add `use App\Filament\Concerns\InKnowledgeGroup;` (whole trait is `getNavigationGroup()` returning `__('knowledge.navigation_group')`, `app/Filament/Concerns/InKnowledgeGroup.php`). Resources use `Heroicon::Outlined...` via `getNavigationIcon(): Heroicon`; use `Heroicon::OutlinedMagnifyingGlass`.

**Untyped URL props** (lines 63-81): keep `mixed` so a forged array reaches validation, not a type error.
```php
#[Url]
public mixed $client = null;
```
Add `q`, `kind`, `tag`, `folder`, `client`, `project`; page number via `WithPagination`. Never put results or the paginator in a public property (RESEARCH anti-pattern).

**Nav label/icon/title** (lines 83-96): `getNavigationLabel()` returning `__('...')`, `getNavigationIcon(): Heroicon`, `getTitle()`.

**Mount normalisation + re-validation per request** (lines 241-271):
```php
public function mount(): void
{
    $filters = $this->filters();
    $this->client = $filters->clientId;
    ...
}
public function filters(): ReportFilters
{
    return ReportFilters::fromInput([ 'client' => $this->client, ... ], TimerClock::now());
}
```
Copy as `filters(): SearchFilters::fromInput([...])`. Drop forged values silently (D-17).

**View data** (lines 284-308): `getViewData()` returns `filters`, `actionUrl`, option lists. Client/project option helpers (lines 315-344) use `Client::query()->withTrashed()` + `CzechCollation::orderBy($query, 'name')`; project options narrowed to the client. Reuse this for the client and project Selects. Tag options: `ListKnowledgeArticles::tagOptions()` (lines 459-470, `Tag::getWithType(TagType::Knowledge->value)->pluck('name','id')`) and `tagIds()` (lines 478-485, UUID filter with `Str::isUuid`).

**Error handling:** `Notification` + `Throwable` imports are already in this file's header; on search failure `report($e)` plus a danger toast with no SQL text (RESEARCH Pitfall 11).

---

### `app/Domain/Knowledge/Queries/SearchFilters.php` (utility, transform)

**Analog:** `app/Domain/Reports/ReportFilters.php`

**Class shape** (lines 32-51, 58-82): `final readonly class` with private constructor and a static `fromInput(array $input)` that never throws.
```php
private static function existingClient(mixed $id): ?string
{
    if (! is_string($id) || ! Str::isUuid($id)) {
        return null;
    }
    return Client::query()->withTrashed()->whereKey($id)->exists() ? $id : null;
}
private static function projectOf(string $clientId, mixed $id): ?string
{ ... Project::query()->withTrashed()->where('client_id', $clientId)->whereKey($id)->exists() ... }
```
Copy `existingClient`/`projectOf` (lines 210-229) for client and project. Folder: `FolderTree::load()->has($id)` then `subtreeIds($id)` (`app/Domain/Knowledge/Queries/FolderTree.php` lines 58, 100-132). Kind: `ArticleKind::tryFrom` per string item. Tags: `tagIds()` pattern from `ListKnowledgeArticles`. Also expose `toQuery()` like `ReportFilters::toQuery()` (lines 151-177) for URLs. Differences: the research says a project need not belong to a chosen client strictly, but UI-SPEC clears a project that no longer fits the client; keep `projectOf` semantics.

---

### `app/Domain/Knowledge/Queries/SearchQuery.php` (utility, transform)

**Analog:** `ReportFilters` for the `final readonly` + static factory shape only. Parsing logic comes from RESEARCH Pattern 5 (no codebase analog).

Concrete excerpt to follow (RESEARCH Code Examples):
```php
preg_match_all('/[\p{L}\p{N}\p{M}]+/u', $word, $m);
$fts   = implode(' & ', array_map(static fn (string $t): string => $t.':*', $m[0]));
$title = implode(' & ', array_map(static fn (string $t): string => $t.':*A', $m[0]));
```
Rules: NFC via `Normalizer::normalize`, 200 chars, 10 words, 64 chars per word, `/^INC-?(\d{1,9})$/iu`; bare number only when the kind filter is non-empty and only `incident`.

---

### `app/Domain/Knowledge/Queries/KnowledgeSearch.php` (query class, read)

**Analog:** `app/Domain/Shared/Database/AccentInsensitiveSearch.php` for the trigram leg; scoped base from `KnowledgeArticle::query()` (`DeniesPartners` trait, `SoftDeletes`, `app/Domain/Knowledge/Models/KnowledgeArticle.php` line 92).

**Trigram predicate** (AccentInsensitiveSearch lines 44-58): call `AccentInsensitiveSearch::where($word, 'knowledge_articles.'.$column, $w, 'or')` inside a closure per word. Column is quoted by the grammar, pattern is bound. `ilike` is forbidden by a test.
```php
$query->where(function (Builder $word) use ($w, $tsq): void {
    $word->whereRaw("search_vector @@ to_tsquery('public.kokpit_cs', ?)", [$tsq]);
    if (mb_strlen($w) >= 3) {
        foreach (['title','body_md','search_causes','search_timeline','search_actions','search_follow_ups'] as $column) {
            AccentInsensitiveSearch::where($word, 'knowledge_articles.'.$column, $w, 'or');
        }
    }
});
```
**Tag filter** (ListKnowledgeArticles `tagsFilter()`): one `whereHas('tags', ... where('tags.type', TagType::Knowledge->value))` per tag (AND semantics, A6). **Folder filter** (ListKnowledgeArticles lines 144-147): `whereIn('knowledge_articles.folder_id', $tree->subtreeIds($selected))`, ids from the tree never from the URL.
**Hard rules:** no `withoutGlobalScopes()`, no `DB::table(` (`tests/Support/EscapeHatchScanner.php`); no `parent_id`/kind hiding (D-04) except the sub-page-of-archived-hub exclusion `orWhereHas('parent')`; sub-page client/project filters resolve through the hub (check `knowledge_articles_page_links_check`). Use the lexicographic ORDER BY from RESEARCH Pattern 3.

---

### `app/Domain/Knowledge/Support/SearchSnippet.php` (utility, transform)

**Analog:** none for escape-then-mark. Namespace/style analog: `app/Domain/Knowledge/Support/*` (final classes, no framework state). Use the RESEARCH "Escape-then-mark" sketch verbatim (split on `\x02`/`\x03`, `str_replace(["\x04","\x05"], ['<','>'])`, `e()` every segment, `<mark>` only here, return `HtmlString`, tolerate unbalanced sentinels). Test with `Tests\Support\KnowledgeHostileCorpus::cases()` (`tests/Support/KnowledgeHostileCorpus.php`, runtime-assembled payloads).

---

### `database/migrations/2026_12_..._add_knowledge_search.php` (migration)

**Analog 1:** `2026_10_30_000100_add_accent_insensitive_search.php`
- Anonymous class `return new class extends Migration`, `declare(strict_types=1)`, a long docblock comment explaining design (copy that style, include Pitfall 9 note about frozen generated column).
- Index creation and naming (lines 69-78, 92-95):
```php
DB::statement(sprintf(
    'CREATE INDEX %s ON %s USING gin (kokpit_search_text(%s) gin_trgm_ops)',
    self::indexName($table, $column), $table, $column));
// indexName(): $table.'_'.$column.'_search_index'
```
Use for title, body_md, the four search_* columns (and affected_system if decided). No CONCURRENTLY (migration runs in a transaction).
- `DB::unprepared(<<<'SQL' ... SQL)` for DDL; `down()` drops indexes before functions (lines 81-90).

**Analog 2:** `2026_10_10_000200_add_project_key_freeze_trigger.php` (lines 28-48) for trigger style:
```php
DB::unprepared(<<<'SQL'
    CREATE OR REPLACE FUNCTION kokpit_guard_project_key() RETURNS trigger LANGUAGE plpgsql AS $$
    BEGIN ... RETURN NEW; END $$
    SQL);
DB::unprepared('CREATE TRIGGER projects_key_frozen_guard BEFORE UPDATE OF key ON projects FOR EACH ROW EXECUTE FUNCTION kokpit_guard_project_key()');
// down(): DROP TRIGGER IF EXISTS ... ON ...; DROP FUNCTION IF EXISTS ...
```
Name new objects with the `kokpit_` function prefix. Use AFTER triggers on the four incident row tables; fire `UPDATE OF` text columns plus `incident_id`; cap each section with `left(..., 50000)`. SQL for `kokpit_cs`, generated `search_vector` and the trigger body is in RESEARCH Patterns 1 and 2 (verified on PG 18.6). `down()` order: triggers, functions, indexes, columns (vector first), then the configuration. Guard config creation with a `pg_ts_config` existence check (A1).
Note: do not run migrations in a worktree.

---

### `app/Providers/KnowledgeServiceProvider.php` (modify) and `resources/css/kokpit-search.css`

**Analog:** itself, lines 36-42:
```php
FilamentAsset::register([
    Css::make('kokpit-prose', resource_path('css/kokpit-prose.css')),
    Css::make('kokpit-diff', resource_path('css/kokpit-diff.css')),
    ...
]);
```
Add `Css::make('kokpit-search', resource_path('css/kokpit-search.css'))` for `mark` and row styles (UI-SPEC "Registry Safety").

---

### `resources/views/filament/pages/knowledge-search.blade.php`

**Analog:** `resources/views/filament/pages/time-report.blade.php` (a GET filter strip form at line ~88, helpers declared at top, `{{ }}` escaped output). Existing Knowledge Blade partials in `resources/views/filament/knowledge/` (`incident-meta.blade.php`, `article-meta.blade.php`) show badge and meta line conventions. Use `x-filament::section`, `callout`, `empty-state`, `pagination`, `badge`. Print the snippet with `{!! !!}` only for the `HtmlString` from `SearchSnippet`.

---

### Test updates and new tests

- `tests/Support/PartnerMatrix.php` "Admin pages" block (lines ~233-244): add
```php
KnowledgeSearchPage::class => ['admin' => true, 'partner' => false, 'reason' => 'Knowledge search covers internal articles, incidents and retrospectives.'],
```
- `tests/Support/ChannelProbe.php` ~1355: `Livewire::test(TimeReportPage::class)->assertForbidden();` copy for the new page; add its URL near line 1385 (`'time report' => TimeReportPage::getUrl()`).
- `tests/Feature/Knowledge/KnowledgeNavigationTest.php` lines 94-97: expected list becomes `['Obecné znalosti', 'Incidenty', 'Retrospektivy', 'Hledání']`.
- `tests/Feature/Search/AccentInsensitiveSearchTest.php`: `accSearchIndexNames()` (lines ~88-100) lists every index ending `_search_index`; extend the written-out expected list and make the rollback test roll the new migration back first.
- `tests/Feature/Schema/KnowledgeSearchSchemaTest.php`: raw-SQL style of `KnowledgeTablesTest.php` (helper prefix `knowledgeTables...` because Pest shares one namespace; use a unique prefix like `knowledgeSearchSchema`), EXPLAIN approach from `accSearchPlan()` (seqscan off, `Bitmap Index Scan`).
- `tests/Feature/Knowledge/KnowledgeSearchPageTest.php`: `Livewire::test(...)`, `actingAs(Canary::admin())`, Partner `Canary::partnerFor($clientId)` then `assertForbidden()` (see `TimeReportTest.php` lines 37, 241-250).
- `tests/Isolation/KnowledgeSearchVisibilityTest.php`: use `Tests\Support\Canary`, `CanaryRegistry`, `KnowledgeFixtures::article()/archived()` as in `KnowledgeScreensTest.php`; a Partner, a Partner without a client and a guest (login redirect) get no result, count, title or snippet.

## Shared Patterns

### Access control for the page
**Source:** `app/Filament/Concerns/EnforcesPageAccessRule.php` + `#[AccessRule(Audience::AdminOnly, reason: ...)]`
**Apply to:** `KnowledgeSearchPage` only. `bootEnforcesPageAccessRule()` runs before `mount()`, so a Partner is refused before any read.

### Fail-closed visibility scope
**Source:** `KnowledgeArticle` uses `DeniesPartners, SoftDeletes` (model line 92); `DeniesPartners` adds `WHERE 1 = 0` for a Partner.
**Apply to:** `KnowledgeSearch` (build on `KnowledgeArticle::query()`, count, ids and headlines all from the same scoped builder).

### Forged-input handling
**Source:** `ReportFilters::fromInput()` (lines 58-82, 210-229)
**Apply to:** `SearchFilters`, the page `mount()` and `filters()`. Silent drop, never `findOrFail`, no distinct error for "exists but not allowed".

### Accent-insensitive matching
**Source:** `AccentInsensitiveSearch::where()/pattern()` and `kokpit_search_text()`.
**Apply to:** the trigram leg and all trigram indexes. Never build `LIKE` by string concatenation.

### Czech-ordered option lists
**Source:** `TimeReportPage::clientOptions()/projectOptions()` with `CzechCollation::orderBy`.
**Apply to:** client and project Selects.

### Localisation
**Source:** `__('knowledge....')` keys in `lang/cs/knowledge.php`; existing `enums.article_kind.*`, `enums.incident_page_type.*`, `knowledge.incidents.sections.*`.
**Apply to:** every string on the page; UI-SPEC copy table goes under a new `search` key.

### Repository hygiene
Fixtures and tests use runtime-assembled hostile payloads (`KnowledgeHostileCorpus`), `example.com`, `/Users/example/`; run `scripts/check-sensitive.sh` before commit.

## No Analog Found

| File | Role | Data Flow | Reason |
|---|---|---|---|
| `SearchSnippet.php` (escape-then-mark) | utility | transform | No existing code escapes first and then adds markup; use the RESEARCH sketch and the hostile corpus for tests. |
| `kokpit_cs` text-search configuration and generated `tsvector` column | migration object | DDL | No existing full-text objects; only trigram. Use RESEARCH Pattern 1 (executed on PG 18.6). |
| Row-text sync triggers (cross-table aggregation) | migration object | event-driven | Existing triggers are row guards (KP001/KP002), not cross-table maintenance; copy only the create/drop style. |
| Result-list Blade with Filament Callout/EmptyState/Pagination | view | request-response | No existing page uses these components together; UI-SPEC is the contract. |

## Metadata

**Analog search scope:** `app/Filament/Pages`, `app/Filament/Concerns`, `app/Domain/Knowledge/{Queries,Support}`, `app/Domain/Reports`, `app/Domain/Shared/Database`, `app/Providers`, `database/migrations`, `tests/{Support,Feature,Isolation}`, `resources/views/filament`.
**Files read:** about 14 (full or targeted ranges).
**Pattern extraction date:** 2026-11-28
