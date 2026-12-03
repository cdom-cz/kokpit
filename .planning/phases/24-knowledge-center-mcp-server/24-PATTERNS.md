# Phase 24: Knowledge Center MCP Server - Pattern Map

**Mapped:** 2026-12-02
**Files analyzed:** 30 new/modified (grouped where one pattern covers several)
**Analogs found:** 26 / 30 (4 have no in-repo analog: the `laravel/mcp` classes themselves)

Owner decisions after research (honored here): ONE `/mcp` endpoint with a route-level any-of `ability:` gate and per-tool ability enforcement (no route group per ability); RESEARCH Open Questions 2-7 follow the RESEARCH recommendations (tags on general articles and hubs only; MCP-only `status` filter; plain-text task input; source `mcp` + causer, token id only if allowlist tolerates it; `get_task` unchanged; hub incident metadata on `update_article`).

All analog paths below were checked as git-tracked source (`routes/*`, `app/*`, `tests/*`, `lang/*`, `database/migrations/*`). No gitignored mirrors are referenced.

## File Classification

| New/Modified File | Role | Data Flow | Closest Analog | Match Quality |
|-------------------|------|-----------|----------------|---------------|
| `composer.json` / `composer.lock` (add `laravel/mcp ^1.3`) | config | n/a | existing `laravel/sanctum` require | n/a |
| `routes/ai.php` | route | request-response | `routes/api.php` (lines 29-51) | role-match (single group instead of per-ability) |
| `app/Domain/Identity/ApiAbility.php` (modify: 4 cases) | model (enum) | n/a | itself, lines 15-21 | exact |
| `lang/cs/kokpit.php` (modify: `api_tokens.abilities.*` labels) | config (i18n) | n/a | `lang/cs/kokpit.php:85` block `api_tokens` | exact |
| `app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php` (verify only) | component | CRUD | itself (`->options(ApiAbility::class)` line 129) | exact (no change expected) |
| `app/Domain/Audit/ActivitySourceLabel.php` (modify: `Mcp = 'mcp'`) | model (enum) | n/a | itself, lines 15-27 | exact |
| `lang/cs/enums.php` (modify: `activity_source_label.mcp`) | config (i18n) | n/a | existing `enums.activity_source_label.api` key | exact |
| `database/migrations/<date>_add_mcp_to_activity_log_source_check.php` | migration | batch | `database/migrations/2026_10_14_000200_add_api_to_activity_log_source_check.php` | exact |
| `app/Http/Middleware/LabelMcpActivitySource.php` | middleware | request-response | `app/Http/Middleware/LabelApiActivitySource.php` | exact |
| `app/Http/Middleware/ThrottleMcpCalls.php` | middleware | request-response | `ApiServiceProvider` limiters (`api-read` / `api-write`) + `ThrottleRequests` | role-match |
| `bootstrap/app.php` (modify: `shouldRenderJsonWhen` + `is('mcp')`) | config | request-response | `bootstrap/app.php:69-71` | exact |
| `config/kokpit.php` (modify: `mcp` block) | config | n/a | `config/kokpit.php:159` `api` block | exact |
| `app/Mcp/Servers/KokpitServer.php` | provider (server) | request-response | none in repo (`laravel/mcp` `Server`) | no analog |
| `app/Mcp/Support/KokpitTool.php` (abstract base) | utility | request-response | none; ability pattern from `routes/api.php` + `ApiAbility` | partial |
| `app/Mcp/Support/ToolErrors.php` | utility | transform | `lang/cs/api.php` + `app/Http/Responses/ApiError` (error mapping) | role-match |
| `app/Mcp/Support/IdempotentToolCall.php` | service | request-response | `app/Http/Middleware/EnsureIdempotency.php` + `IdempotencyStore` | exact (logic), different carrier |
| `app/Mcp/Support/ArticleReader.php` | service | CRUD (read) | `KnowledgeSearch::within()` / `ArticleMarkdownExport` pre-check | role-match |
| `app/Mcp/Support/PlainSnippet.php`, `PlainTextToHtml.php` | utility | transform | none (small helpers; snippet source `SearchHit`) | no analog |
| `app/Mcp/Tools/Knowledge/{SearchKnowledge,ListRecent,ListFoldersAndTags,GetArticle}.php` | tool | request-response (read) | `KnowledgeSearch` consumers + `ArticleMarkdownExport` | role-match |
| `app/Mcp/Tools/Knowledge/{CreateArticle,CreateIncident,AddIncidentPage,OpenRetrospective,UpdateArticle,CreateTag}.php` | tool | CRUD (write) | `SaveArticle` call sites; `EnsureIdempotency` for create | role-match |
| `app/Domain/Knowledge/Actions/CreateKnowledgeTag.php` | service (Action) | CRUD | `CreateFolder.php` / `CreateRetrospective.php` (advisory-lock get-or-create) | role-match |
| `app/Domain/Knowledge/Queries/` visible-count query (D-27) | service | transform | `FolderTree::load()` | role-match |
| `app/Mcp/Tools/Crm/{ListClients,GetClient,ListProjects,GetProject,ListTasks,GetTask}.php` | tool | request-response (read) | `app/Http/Controllers/Api/V1/ProjectController.php` | exact (logic reuse) |
| `app/Domain/Api/Lookups/{ClientLookup,ProjectLookup,TaskLookup}.php` | service | request-response | inline queries in `ProjectController::index()` | role-match (extract) |
| `app/Mcp/Tools/Crm/{CreateTask,UpdateTask,AddTaskComment}.php` | tool | CRUD (write) | `CreateTask`/`UpdateTask`/`AddTaskComment` Actions | role-match |
| `tests/Support/PartnerMatrix.php` (modify: `mcpEndpoint()`) | test support | n/a | `PartnerMatrix::apiEndpoints()` lines 314-348 | exact |
| `tests/Audit/McpAccessTest.php` | test | request-response | `tests/Isolation/ApiAccessTest.php` | exact |
| `tests/Support/McpHttp.php` | test support | request-response | `tests/Support/ApiFixtures.php` | role-match |
| `tests/Feature/Mcp/*.php` | test | request-response | `tests/Feature/Api/ApiActivitySourceTest.php`, `IdempotencyTest.php`, `LookupTest.php` | role-match |
| `tests/Arch/McpSeamTest.php` | test | n/a | `tests/Arch/KnowledgeSeamTest.php`, `QueryEscapeHatchTest.php` | role-match |
| `tests/Concurrency/McpIdempotencyConcurrencyTest.php` | test | event-driven | `IdempotencyConcurrencyTest.php` (named in RESEARCH) | exact |

## Pattern Assignments

### `routes/ai.php` (route, request-response)

**Analog:** `routes/api.php` lines 5-16, 29-31 (credential + ability + throttle on every route, no bare route) and RESEARCH Pattern 1.

Deviation owned by the owner decision: one group, any-of ability, throttle chosen per tool.

**Core pattern to copy** (from `routes/api.php:30`, adapted):
```php
// existing: one ability per group
Route::middleware(['auth:sanctum', 'abilities:'.ApiAbility::TimeRead->value, 'throttle:api-read'])->group(function (): void { ... });
```
New:
```php
use App\Domain\Identity\ApiAbility;

Route::middleware([
    'auth:sanctum',
    // `ability:` (singular) is CheckForAnyAbility = any-of; `abilities:` (plural) is all-of. Use the singular here.
    'ability:'.implode(',', [ApiAbility::KnowledgeRead->value, ApiAbility::KnowledgeWrite->value, ApiAbility::CrmRead->value, ApiAbility::CrmWrite->value]),
    LabelMcpActivitySource::class,
    ThrottleMcpCalls::class,
])->group(static function (): void {
    Mcp::web('/mcp', KokpitServer::class);   // wrapped so the GET/DELETE 405 closures inherit auth:sanctum (Pitfall 1)
});
```
Header comment should mirror `routes/api.php:18-27` and state the replaced guarantee: route gate is any-of, the tool is the authorization unit, a structural walk test enforces it. Do NOT call `Mcp::oauthRoutes()`.

---

### `app/Domain/Identity/ApiAbility.php` (enum, modify)

**Analog:** itself, lines 15-21 and 36-39.
```php
enum ApiAbility: string implements HasLabel
{
    case TimeRead = 'time:read';
    ...
    case ContactsRead = 'contacts:read';

    public function getLabel(): string
    {
        return __('kokpit.api_tokens.abilities.'.str_replace(':', '_', $this->value));
    }
```
Add `KnowledgeRead = 'knowledge:read'`, `KnowledgeWrite = 'knowledge:write'`, `CrmRead = 'crm:read'`, `CrmWrite = 'crm:write'`. Add Czech labels at `lang/cs/kokpit.php` `api_tokens.abilities.knowledge_read` etc. (block starts line 85). Token screen reads `ApiAbility::cases()` (`ListApiTokens.php:129`, `:353`) and `IssueApiToken` takes values from the enum, so no screen change; extend `tests/Feature/Api/IssueApiTokenTest.php` and `ApiTokenScreenTest.php`. Check `ApiDocs`/`ApiDocumentationHygieneTest` do not enumerate abilities in a way that new cases break.

---

### `database/migrations/<date>_add_mcp_to_activity_log_source_check.php` (migration)

**Analog:** `database/migrations/2026_10_14_000200_add_api_to_activity_log_source_check.php` (whole file, lines 5-20).
```php
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE activity_log DROP CONSTRAINT activity_log_source_check');
        DB::statement("ALTER TABLE activity_log ADD CONSTRAINT activity_log_source_check CHECK (source IN ('web', 'console', 'job', 'webhook', 'api'))");
    }
};
```
New list: `'web', 'console', 'job', 'webhook', 'api', 'mcp'`. Per CLAUDE.md do not run it in a worktree. Pair with `ActivitySourceLabel::Mcp = 'mcp'` (`app/Domain/Audit/ActivitySourceLabel.php:17-23`, label via `__('enums.activity_source_label.'.$this->value)`) and the `lang/cs/enums.php` key.

---

### `app/Http/Middleware/LabelMcpActivitySource.php` (middleware, request-response)

**Analog:** `app/Http/Middleware/LabelApiActivitySource.php` (lines 5-26), copy verbatim with `ActivitySourceLabel::Mcp`:
```php
final class LabelApiActivitySource
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response */
        return app(ActivitySource::class)->as(ActivitySourceLabel::Api, fn (): Response => $next($request));
    }
}
```
Test analog: `tests/Feature/Api/ApiActivitySourceTest.php` (simulates web context with `app()->instance(ActivitySource::class, new ActivitySource(fn (): bool => false))`, real Sanctum token via `ApiFixtures::token`, reads raw rows through `DB::table('activity_log')`). The label must come from the execution context only (nothing in the request chooses it).

---

### `app/Http/Middleware/ThrottleMcpCalls.php` (middleware, request-response)

**Analog:** limiters in `app/Providers/ApiServiceProvider.php:42-45` and bucket identity `:64-69`.
```php
RateLimiter::for('api-read', static fn (Request $request): Limit => Limit::perMinute((int) config('kokpit.api.rate_limit.read'))
    ->by(self::bucketKey($request)));
RateLimiter::for('api-write', ...);
private static function bucketKey(Request $request): string
{
    $tokenId = $request->user()?->currentAccessToken()?->getKey();
    return is_scalar($tokenId) ? (string) $tokenId : (string) $request->ip();
}
```
Pattern: parse the JSON-RPC body defensively (`method === 'tools/call'`, `params.name` in the write-tool list from `KokpitServer`), then delegate to the framework `ThrottleRequests` with limiter name `api-write` or `api-read` (e.g. `app(ThrottleRequests::class)->handle($request, $next, 'api-write')`). Unparsable body falls back to `api-read` (Pitfall 9). Must run after `auth:sanctum`. Reuse the named limiters, add no new one (D-17). Test analog: `tests/Feature/Api/RateLimitTest.php`.

---

### `bootstrap/app.php` (modify)

**Analog:** lines 69-71.
```php
$exceptions->shouldRenderJsonWhen(
    fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
);
```
Add `|| $request->is('mcp')` (F15). Aliases for `ability` / `abilities` already registered (comment at lines 56-57); verify `ability` (any-of) is registered too, not only `abilities`.

---

### `config/kokpit.php` (modify)

**Analog:** the `api` block at line 159 (`'api' => ['rate_limit' => ['read' => 120, 'write' => 60], 'docs_rate_limit' => 60, 'page_size' => [...]`). Add `'mcp' => ['max_article_bytes' => 512000, 'page_size' => 20]`.

---

### `app/Mcp/Support/KokpitTool.php` and the tools (tool, request-response)

**Analog:** no in-repo MCP code. Use RESEARCH "Pattern 1" sketch and "Tool skeleton" (24-RESEARCH.md lines 259-270, 403-437). The repo-side conventions to copy:
- Ability constant tied to the enum, never a string literal: `ApiAbility::X->value` (as in `routes/api.php:30`).
- Czech error text from a lang file, English tool/parameter descriptions (D-05, D-20).
- Every tool validates with `$request->validate()` because the server does not enforce `inputSchema`.
- Tools never build queries with `DB::table` or `withoutGlobalScopes` (`tests/Arch/QueryEscapeHatchTest.php`).

`shouldRegister()` returns `$request->user()?->tokenCan(static::requiredAbility()->value) === true`; `handle()` re-checks.

---

### `app/Mcp/Support/IdempotentToolCall.php` (service, request-response)

**Analog:** `app/Http/Middleware/EnsureIdempotency.php` lines 27-89 and `app/Domain/Api/Idempotency/IdempotencyStore.php` (`claim`, `complete`, `release`). Copy the key pattern and the outcome switch; the carrier changes from a header to a tool argument (F2).

**Key pattern** (line 28) and **claim switch** (lines 44-89):
```php
private const string KEY_PATTERN = '/\A[\x21-\x7E]{1,255}\z/';
$tokenId = $request->user()?->currentAccessToken()?->getKey();
$hash = hash('sha256', $request->method()."\n".$request->path()."\n".$request->getContent());
$claim = $this->store->claim($tokenId, $key, $hash);
switch ($claim->outcome) {
    case IdempotencyOutcome::Replay:     /* return stored body */
    case IdempotencyOutcome::Mismatch:   /* 422-style refusal */
    case IdempotencyOutcome::InProgress: /* 409-style "try again" */
    case IdempotencyOutcome::Claimed:    break;
}
try { $response = $next($request); } catch (Throwable $e) { $this->store->release($row); throw $e; }
if ($response->isSuccessful()) { $this->store->complete($row, $status, $body); } else { $this->store->release($row); }
```
MCP changes: hash = `sha256(toolName + canonical JSON of arguments excluding idempotency_key)`; store a successful tool result only (an `isError` result releases the key); messages are Czech tool errors (extend `lang/cs/api.php` keys `idempotency_key_invalid/_reused/_in_progress` or add `lang/cs/mcp.php`). Applies to `create_article`, `create_incident`, `create_task`, `add_task_comment` (D-12, D-31). Tests: `tests/Feature/Api/IdempotencyTest.php`, concurrency analog `IdempotencyConcurrencyTest.php`.

---

### `app/Mcp/Tools/Knowledge/{SearchKnowledge,ListRecent}.php` (tool, request-response read)

**Analog:** `app/Domain/Knowledge/Queries/KnowledgeSearch.php`. `within()` at lines 90-93 only adds predicates to a scoped builder; `search()` line 108, `recent()` line 172, page size constant `PER_PAGE` = 20.
```php
public static function within(Builder $scoped): self { return new self($scoped); }
public function search(SearchQuery $query, SearchFilters $filters, int $page = 1): LengthAwarePaginator
public function recent(SearchFilters $filters, int $page = 1): LengthAwarePaginator
```
Pattern: `KnowledgeSearch::within(KnowledgeArticle::query()->where('knowledge_articles.sensitive', false))->search(SearchQuery::parse($q), SearchFilters::fromInput($in), $page)`. Result mapping: `SearchHit::$snippet` is an `HtmlString`; strip via `html_entity_decode(strip_tags($hit->snippet->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8')` (RESEARCH F12). Empty query returns an empty paginator; the tool description should point to `list_recent`. `recent()` lists sub-pages only if the kind filter contains `incident_page` (PD-22-1).

---

### `app/Mcp/Tools/Knowledge/GetArticle.php` + `ArticleReader` (tool, request-response read)

**Analog:** `app/Domain/Knowledge/Export/ArticleMarkdownExport.php` lines 46-75; full tool skeleton in RESEARCH lines 403-437.
```php
public function handle(User $actor, string $articleId): string
{
    if (! Str::isUuid($articleId)) { throw $this->notFound($articleId); }
    $article = KnowledgeArticle::query()->withTrashed()->with([...])->whereKey($id)->first();
    ...
    if (Gate::forUser($actor)->denies('export', $article)) { throw $this->notFound($id); }
    if ($article->sensitive) { throw new SensitiveArticleNotExportable; }
```
The exporter uses `withTrashed()` (F11), so `ArticleReader::visible($id)` must first resolve the id through the scoped builder (`KnowledgeArticle::query()->where('sensitive', false)->whereKey($id)`; sub-page requires a live hub) and return the identical not-found for unknown, malformed, archived, sensitive. Only then call the exporter. Return `Response::structured` data `{article_id, kind, version, redaction_no}` (F4). Body ceiling: `strlen($text) > config('kokpit.mcp.max_article_bytes')` returns a Czech error, never a truncated text.

---

### `app/Mcp/Tools/Knowledge/ListFoldersAndTags.php` + visible-count query (D-27)

**Analog:** `app/Domain/Knowledge/Queries/FolderTree.php` (`load()` counts active general articles per folder; no sensitive predicate, F7). Copy its structure but build the counts on the same `sensitive = false` scoped Eloquent builder; tag counts via `spatie/laravel-tags` with `TagType::Knowledge` only. No `DB::table`.

---

### `app/Mcp/Tools/Knowledge/{CreateArticle,CreateIncident,AddIncidentPage,OpenRetrospective,UpdateArticle}.php` (tool, CRUD write)

**Analog:** `app/Domain/Knowledge/Actions/SaveArticle.php`.
- Imports and exception set (lines 7-28): `SecretGuardRefused`, `StaleArticle`, `ArticleWriteFailed`, `ModelNotFoundException`, `AuthorizationException`, `ValidationException`.
- Signatures: `create(User $actor, ArticleInput $input, bool $acknowledge = false)` line 96; `createOfKind(User $actor, ArticleKindColumns $kind, ArticleInput $input, bool $acknowledge = false)` line 115; `update(...)` line 169 with `int $expectedVersion` (no default, docblock line 157) and `int $expectedRedactionNo` (no default).
- Always pass `acknowledge: false` (D-15); never expose it.
- Kind routing table: RESEARCH Pattern 3 (24-RESEARCH.md lines 280-291). Route by the stored kind, never client input. Hub rows: `ChangeIncidentCauses|Timeline|Actions|FollowUps::add` inside one `DB::transaction`; retrospective body via `RetrospectiveSections::compose`.
- Exception mapping to Czech (RESEARCH lines 442-446 and Pitfall 6): `StaleArticle` (`currentVersion`, `redactionChanged`), `SecretGuardRefused` and `IncidentEntryGuardRefused` (rule + line only, from `knowledge.guard.finding` / `knowledge.guard.rules.*`), `ModelNotFoundException`, `AuthorizationException`, `ValidationException`, `InvalidRetrospectiveSection`.
- Update semantics: tool fills omitted title/body/classification from the stored row; sensitive may be set, never cleared; `client_visible` never read or written. `SaveOutcome::ClassificationChanged` (tags-only) creates no version.
- Guard test pins: `tests/Arch/KnowledgeSeamTest.php:867-879` (no default for expected numbers); MCP code must not write `body_md`, `version_no`, `redaction_no`.

---

### `app/Domain/Knowledge/Actions/CreateKnowledgeTag.php` (service Action, CRUD get-or-create)

**Analog:** `app/Domain/Knowledge/Actions/CreateRetrospective.php` (get-or-create guarded by `pg_advisory_xact_lock(hashtextextended(...))`; confirm exact lines when planning) and `SaveArticle::syncKnowledgeTags` (case-insensitive match, `TagType::Knowledge`). Compare via DB function `kokpit_search_text` (`AccentInsensitiveSearch`); tag `name` is a JSON column (spike per Assumption A4). Lives in the Knowledge domain, not `app/Mcp`.

---

### `app/Domain/Api/Lookups/*` and `app/Mcp/Tools/Crm/{List,Get}{Clients,Projects,Tasks}.php` (service/tool, request-response read)

**Analog:** `app/Http/Controllers/Api/V1/ProjectController.php`.
```php
public const array FILTERS = ['name', 'client'];                     // line 38
$projects = QueryBuilder::for(Project::query()->selectable())        // line 65
    ->allowedFilters(AllowedFilter::partial('name'),
        AllowedFilter::callback('client', static fn (Builder $query, mixed $value): Builder => $query->where('projects.client_id', $value)))
    ...
return ProjectResource::collection($projects);

public function show(string $project, ReferenceResolver $refs): ProjectResource   // line 88
{
    $found = $refs->selectableProject($project);
    if ($found === null) { abort(404, __('api.errors.not_found')); }
    return new ProjectResource($found);
}
```
Pattern: extract the base builders (`Project::query()->selectable()`, tasks `whereIn('tasks.project_id', Project::query()->selectable()->select('projects.id'))`, `Client::query()`) into `App\Domain\Api\Lookups\*`, used by both the REST controllers and the MCP tools; output through `ProjectResource::make($m)->resolve()` etc. (`id, client_id, key, name, status, priority` for projects). References through `ReferenceResolver::selectableClient/Project/Task` (returns null for malformed -> same Czech `__('api.errors.not_found')`, D-24). MCP-only `status` filter (OQ3) uses `ProjectStatus` enum values; REST untouched. MCP page size 20 (not REST 50). Test analog: `tests/Feature/Api/LookupTest.php` (assert the resource key allow-list).

---

### `app/Mcp/Tools/Crm/{CreateTask,UpdateTask,AddTaskComment}.php` (tool, CRUD write)

**Analog:** the Actions.
- `CreateTask::handle(User $actor, Project $project, array $data, ?Task $parent = null): Task` (line 84).
- `UpdateTask::handle(User $actor, Task $task, array $data): Task` (line 100); `$data` accepts billing/board keys (F8), so the tool allowlists `title, description, status, priority, start_date, due_date, assignee_id, requester_id, tags` and builds `$data` only from keys the caller sent (Pitfall 12).
- `AddTaskComment::handle(User $actor, Task $task, string $body, bool $internal = false, bool $escalation = false): TaskComment` (line 45): call with `internal: true, escalation: false` always; never expose either flag; no activity row (docblock: "never written to the activity log").
- Plain text in -> `PlainTextToHtml` -> Action (the Action still runs `RichText::clean`). Do not use a Markdown renderer (`KnowledgeSeamTest.php:483`).
- Resolve the project/task with `ReferenceResolver`; acting user = `$request->user()` (token owner, D-29). Idempotency for create_task and add_task_comment via `IdempotentToolCall`. Catch `ValidationException` (field errors) and map to Czech tool errors.

---

### `tests/Support/PartnerMatrix.php` + `tests/Audit/McpAccessTest.php` (test, request-response)

**Analog (matrix):** `PartnerMatrix::apiEndpoints()` lines 314-348 (`'api.v1.clients.index' => ['ability' => 'time:read', 'admin' => true, 'partner' => false, 'reason' => '...']`). Add `mcpEndpoint()` declaring the route and one row per tool `['ability' => ..., 'write' => bool, 'admin' => true, 'partner' => false, 'reason' => ...]`, and include it in `problems()` (line 833).

**Analog (test):** `tests/Isolation/ApiAccessTest.php`, header comment lines 12-19 and helpers lines 21-60 (walk the route collection, derive middleware with `gatherMiddleware()`, `Sanctum` tokens from `ApiFixtures`, canaries from `CanaryRegistry`). Note `apiWalkRoutes()` filters `str_starts_with($route->uri(), 'api/v1/')`, so `/mcp` is invisible to it (Pitfall 14): write a parallel walk for `mcp`. Assert: GET/POST/DELETE `/mcp` guest, Partner token (with all abilities), revoked, expired, deactivated Admin -> 401 JSON; an Admin token lacking an ability does not see the tool in `tools/list` and `tools/call` is refused; structural walk over `KokpitServer` tools (every tool extends `KokpitTool`, declares one ability, write tools not read-only). `RouteAuditTest` must stay green (every route has `auth:sanctum`).

**HTTP helper:** `tests/Support/McpHttp.php`, body/header builder from RESEARCH lines 453-466 (headers `MCP-Protocol-Version`, `Mcp-Method`, `Mcp-Name` must match the body); model fixtures on `tests/Support/ApiFixtures.php` (`ApiFixtures::admin()`, `::client()`, `::token($admin, ['time:write'])`). Secret-guard fixtures must be assembled with `Tests\Support\SecretFixtures` at runtime.

---

### `tests/Arch/McpSeamTest.php` (test)

**Analog:** `tests/Arch/KnowledgeSeamTest.php` (allowlist of files that may write `body_md`, `version_no`, `redaction_no`; Markdown renderer rule line 483) and `tests/Arch/QueryEscapeHatchTest.php` (no `DB::table` / `withoutGlobalScopes`, empty allowlist). Assert for `app/Mcp/**`: no escape hatches, no guarded column writes, no Markdown converter, every tool class extends `KokpitTool` and is registered in `KokpitServer`. Check `tests/Arch/ActivityAllowlistTest.php` tolerates source `mcp` and any `token_id` property (Assumption A5).

## Shared Patterns

### Credential, ability, limit on every route
**Source:** `routes/api.php:18-31` and `ApiServiceProvider.php:30-37` (Partner / deactivated / non-Admin owner refused with 401 by one choke point).
**Apply to:** `routes/ai.php` only; the choke point is inherited by `auth:sanctum` with no code change.

### Czech user-facing errors, English tool descriptions
**Source:** `lang/cs/api.php` (`api.errors.not_found`, `idempotency_key_*`), `lang/cs/knowledge.php` (`knowledge.guard.finding`, `knowledge.guard.rules.*`).
**Apply to:** `ToolErrors` and every tool; add `lang/cs/mcp.php` for MCP-only texts (`not_found`, `stale`, `article_too_large`, `ability_missing`). Never include a value, title or body in an error.

### One visibility scope (D-13)
**Source:** `KnowledgeSearch::within()` (`KnowledgeSearch.php:90-93`) plus global `PartnerScope` and `SoftDeletes` on `KnowledgeArticle`.
**Apply to:** `search_knowledge`, `list_recent`, `get_article`, `update_article`, `list_folders_and_tags`: one shared base builder with `sensitive = false`, identical not-found for unknown/malformed/archived/sensitive.

### Writes only through Actions
**Source:** `SaveArticle`, kind Actions, `CreateTask`, `UpdateTask`, `AddTaskComment` (all take a `User $actor` and `Gate::forUser($actor)->authorize(...)` inside).
**Apply to:** all write tools. MCP layer only validates, enforces ability, maps exceptions, shapes output.

### Activity log: metadata only, source label by middleware
**Source:** `LabelApiActivitySource` + `ActivitySourceLabel` + CHECK migration.
**Apply to:** `LabelMcpActivitySource`; tests assert no title/body/tag name/comment text in `activity_log.properties`.

### Fictional data in tests
**Source:** `ApiFixtures`, `SecretFixtures`, `CanaryRegistry` (seeds sensitive, archived, incident, sub-page, retrospective canaries per client).
**Apply to:** all new tests; use `example.com`, company ID `12345678`, `/Users/example/`.

## No Analog Found

| File | Role | Data Flow | Reason |
|------|------|-----------|--------|
| `app/Mcp/Servers/KokpitServer.php` | server | request-response | No MCP code exists; follow `laravel/mcp` docs and RESEARCH F14: tools-only capabilities, drop `resources/*` and `prompts/*` from `$methods`, `defaultPaginationLength = 50`, English `instructions` |
| `app/Mcp/Support/PlainSnippet.php`, `PlainTextToHtml.php` | utility | transform | New small helpers; behavior specified in RESEARCH F9 and F12 |
| `tests/Feature/Mcp/*` tool-level tests using `KokpitServer::tool(...)` | test | request-response | Package test helpers are new; keep the HTTP-level walk as the authority (Assumption A2) |
| Route cache check (`route:cache` with package closure routes) | config | n/a | Verify once after merge (Assumption A1); `zerops.yml` runs `optimize` |

## Metadata

**Analog search scope:** `routes/`, `bootstrap/`, `app/Domain/{Api,Audit,Identity,Knowledge,Tasks}`, `app/Http/{Controllers/Api,Middleware}`, `app/Providers`, `app/Filament/Resources/ApiTokenResource`, `database/migrations`, `lang/cs`, `config/kokpit.php`, `tests/{Audit,Isolation,Feature/Api,Arch,Support}`
**Files scanned:** about 45 (read or grepped)
**Pattern extraction date:** 2026-12-02
