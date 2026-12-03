# Phase 24: Knowledge Center MCP Server - Research

**Researched:** 2026-12-02
**Domain:** Remote MCP server (Streamable HTTP) inside a Laravel 13 / Filament 5 / Sanctum application; reuse of existing knowledge, search, export and task Actions behind Sanctum abilities
**Confidence:** HIGH (stack and internal reuse), MEDIUM (third-party MCP client compatibility)

<user_constraints>
## User Constraints (from CONTEXT.md)

### Locked Decisions

**Scope amendment (owner decision, 2026-12-02):** the ROADMAP goal of Phase 24 says "search and read". The owner extended it during discuss-phase to **create and update** of every article kind (no file or image upload). The ROADMAP goal and `Requirements: TBD` for Phase 24 must be amended to match, and the planner must define requirement IDs (the v2 line `API-01` in REQUIREMENTS.md covers "REST API and MCP"; this phase delivers only the MCP part, and the REST API for knowledge stays deferred).

**Second scope addition (owner decision, 2026-12-02):** the MCP server also **reads clients, projects and tasks**, because knowledge work refers to them (article client and project links). **Third scope addition (same day):** it can also **create and update tasks and write comments on tasks**.

Out of this phase: writing clients or projects over MCP, task move, archive, restore, escalation, checklist and timer over MCP, a REST API for knowledge, Partner access through MCP, sharing a article with a client through MCP, image/file upload or download, version history, archive and restore, deletion, MCP resources and prompts, OAuth.

#### Transport and authentication
- **D-01:** Transport is a **remote HTTP MCP endpoint inside the same Laravel application** (Streamable HTTP, for example under `/mcp`). No stdio / artisan transport. Same deploy, same database, same scopes. — **Reversibility:** costly — clients are configured with the URL and a second transport would need its own security tests.
- **D-02:** Authentication is a **Sanctum bearer token of an active Admin** with new ability **`knowledge:read`** (reads) and separate ability **`knowledge:write`** (create and update). It follows the REST API pattern in `routes/api.php`: one route group per ability, `auth:sanctum` + `abilities:` + a throttle, no route without a credential check, ability check and limit. OAuth 2.1 is deferred.
- **D-03:** **Partner never connects.** A Partner token is refused with 401 by the token guard, exactly like the finance routes. The MCP endpoint is declared Admin-only in the Partner permission matrix (`tests/Support`, `PartnerMatrix`, `RouteRules`) in the same pull request, and the Partner audit stays green.
- **D-04:** Tokens are issued through the **existing token management**; the only change is that `knowledge:read` and `knowledge:write` appear in the ability choice (`App\Domain\Identity\ApiAbility`). No new screen. (Planner: verify where the Admin creates API tokens today and add the abilities there.)

#### Tools
- **D-05:** The server exposes **tools only**, no MCP resources and no prompts. Tool descriptions and parameter descriptions for the AI client are in English.
- **D-06:** Read tools: **`search_knowledge`** (the same search as the panel, Phase 22: query, filters kind / tag / folder / client / project, classic pages of 20, one snippet per result, same ranking), **`get_article`**, **`list_folders_and_tags`** (folder tree and knowledge tags, so a client can filter without guessing names), **`list_recent`** (recently changed knowledge, the equivalent of the empty-query listing in Phase 22 D-15).
- **D-07:** `get_article` returns the **canonical export of Phase 23** (the `ArticleMarkdownExport` class: YAML front matter plus the original Markdown body, byte for byte). One source of truth with Copy as Markdown for AI; the MCP layer never builds a second format. Beside the text it may add structured metadata (id, kind, version) so a client can call update with the right version.
- **D-08:** **All article kinds** are readable: general article, incident hub, incident sub-page, retrospective. The export rules of Phase 23 D-15 apply as they are (structured incident rows and the retrospective time overview are not merged in).
- **D-09:** Write tools: **create** and **update** for every kind (general article, incident hub with sub-pages, retrospective). No upload of files or images, no delete, no archive or restore. Incident structured rows (causes, timeline, actions, follow-ups) are created with the incident through the same domain action as the panel (planner to confirm the exact input shape against Phase 21).
- **D-10:** Writes go through the **same save action as the panel (`SaveArticle`)**, so the secret guard, the version row, the optimistic concurrency check and the activity log apply unchanged. `update` requires the **base version** the client read; a stale version is rejected with a notice instead of overwriting (Phase 18 KB-08). No new write path may exist beside `SaveArticle`.
- **D-11:** Create may set **client and project links** like the panel. **The share switch (`client_visible`) is never set or visible to MCP**; the automatic withdrawal of sharing when the link changes (Phase 23 D-04) applies unchanged. Marking an article **sensitive** is allowed through MCP; clearing the mark is not.
- **D-12:** Create honours an optional **idempotency key** like the REST create routes (`EnsureIdempotency`), so a retried call does not create a duplicate. The planner decides how the key travels in an MCP call (tool argument or header).

#### Visibility and sensitivity
- **D-13:** MCP shares **one scope with the panel** (same Policies and global scope as Phase 22 D-17): the search and listing queries only add predicates to an already scoped builder. No separate visibility code for MCP.
- **D-14:** **Sensitive articles are hidden everywhere through MCP as "not found"**: absent from `search_knowledge` and `list_recent`, and `get_article` and `update` answer not found. Existence is never revealed, in line with the export (Phase 23 D-17, D-18). This follows the principle that sensitive content never leaves the server toward an AI client.
- **D-15:** A secret-guard finding on a write: an **unambiguous secret is refused**; an **ambiguous finding is also refused** and the article is not saved. There is **no override over MCP**; the Admin saves it in the panel where the explicit acknowledgment exists. The refusal message names the rule and the line, never the value.
- **D-16:** MCP never returns **archived** articles (Phase 22 D-02), **version history**, or **images**. `kokpit-attachment:<uuid>` references stay in the body unchanged and are not resolved.

#### Limits, audit and errors
- **D-17:** Rate limits **reuse `throttle:api-read` and `throttle:api-write`** per token. No new limiter.
- **D-18:** `search_knowledge` and `list_recent` page by **20** like the panel (Phase 22 D-11). `get_article` returns the **whole body with no truncation** (the export must stay byte for byte); a body above a fixed ceiling is answered with an error, never a shortened text. The ceiling value is the planner's call.
- **D-19:** The **activity log records writes** (create, update) like the panel, with the channel marked as MCP and the token identity, and **metadata only, never a title or a body**. Reads are not logged.
- **D-20:** Tool errors (not found, secret guard, version conflict, rate limit, invalid input) are **Czech messages from `lang/cs`** and never contain a sensitive value or reveal a hidden article. Tool and parameter descriptions for the AI client remain English (D-05).

#### Clients, projects and tasks (read; tasks also write)
- **D-21:** MCP offers read tools **`list_clients`, `get_client`, `list_projects`, `get_project`, `list_tasks`, `get_task`**. Filters follow the REST lookups (projects by client and status, tasks by project and status). Archived clients and projects are not returned. Clients and projects have **no write tool**; the task write tools are D-28 to D-31.
- **D-22:** Reads sit behind a **new ability `crm:read`**, separate from `knowledge:read` and `knowledge:write`, in their own route group with `auth:sanctum` + `abilities:` + `throttle:api-read`. A token for knowledge alone cannot read CRM data and the reverse.
- **D-23:** Results **reuse the REST lookup resources and fields** of `/api/v1` (`ClientController`, `ProjectController`, `TaskController` and their resources), with no new projection, so the two surfaces cannot diverge. Any field the REST lookups hide (rates, prices, finance, contacts as personal data) stays hidden over MCP; the planner must confirm this field by field. Admin only, Partner token refused 401 (D-03), and the new routes and tools are declared in the Partner matrix.
- **D-24:** The read tools return the same **Czech not-found message** for unknown and malformed references as the REST lookups (D-20).
- **D-28:** Write tools **`create_task`** and **`update_task`**, plus **`add_task_comment`**, sit behind a **new ability `crm:write`** (route group with `auth:sanctum`, `abilities:crm:write`, `throttle:api-write`). Task writes call the existing Actions **`CreateTask`**, **`UpdateTask`** (and **`UpdateTaskDescription`** where it applies) and **`AddTaskComment`**, so the KEY-N numbering (gap-free under concurrency), RichText cleaning, project and people rules, subtasks, task tags, validation errors and policies behave exactly as in the panel. No second write path. No move, archive, restore, escalation, checklist toggle or timer over MCP.
- **D-29:** The acting user is the **Admin who owns the token**, so the author, the requester or assignee defaults and the notifications are those of an Admin in the panel (`TaskNotifier` runs normally).
- **D-30:** A comment written over MCP is **always internal** (`is_internal = true`, never an escalation): the Partner never sees it and receives no notification. The tool has no argument to change that. Comments are append-only, as in the panel; no edit or delete.
- **D-31:** `create_task` and `add_task_comment` honour an **idempotency key** like D-12, so a retry creates neither a duplicate task nor a duplicate comment. `update_task` follows the Action's own conflict rules (planner to check whether UpdateTask has a concurrency guard and, if not, whether MCP needs an expected-state argument). Tool errors are Czech, `lang/cs` (D-20). Activity log: writes of tasks are logged as the panel logs them with channel MCP; comments are never written to the activity log (as `AddTaskComment` states).

#### Tags
- **D-25:** MCP offers a write tool **`create_tag`** for **knowledge tags only** (`TagType::Knowledge`; client tags are never listed, created or attached). The name is unique ignoring case and diacritics, so a duplicate request returns the existing tag instead of a second one. It sits behind `knowledge:write`. **No rename and no delete** over MCP (and none exist in the panel, Phase 19 D-04).
- **D-26:** Tags are **attached and detached through create and update of the article** (`SaveArticle`), for every kind (general article, incident hub, sub-page, retrospective), sharing the one tag list. The save writes the version and the activity log as in the panel; the log holds metadata only, never tag names beyond what the panel logs. A tag change that is the only change follows the panel's rule for whether it creates a version (planner to confirm in Phase 19).
- **D-27:** `list_folders_and_tags` returns the folder tree and the knowledge tags **with a count of articles**, counted only over articles the viewer may see (sensitive and archived are not counted), so a client can find an existing tag before creating one and the count reveals nothing about hidden articles.

### Claude's Discretion
- MCP implementation package versus hand-written JSON-RPC (for example the first-party `laravel/mcp`), subject to AGPL compatibility and the Laravel version; research to decide.
- Exact tool names, argument names, JSON schemas and the structure of tool results.
- Pagination mechanics (page number or cursor), the body-size ceiling value, how the idempotency key is carried, the exact input shape for incident structured rows.
- Where the MCP code lives (suggested: `app/Domain/Knowledge/` actions reused, a thin `app/Mcp/` or `app/Http/Mcp/` layer).

### Deferred Ideas (OUT OF SCOPE)
- REST API for knowledge (remains `API-01`, next milestone).
- Partner access through MCP (shared articles only).
- OAuth 2.1 for MCP clients.
- MCP resources and prompts.
- A dedicated MCP screen with connection instructions in the panel.
- Reading version history, archive and restore, delete and image upload or download over MCP.
- Override of an ambiguous secret-guard finding over MCP.
- Logging of reads in the activity log.
- Renaming and deleting tags over MCP (no such function in the panel either).
- Writing clients or projects over MCP; task move, archive, escalation, checklist and timer over MCP.
- Visible (client-facing) comments over MCP.
</user_constraints>

<phase_requirements>
## Phase Requirements

No requirement IDs were assigned (ROADMAP says `TBD`). Proposed IDs, all children of the v2 line `API-01` ("REST API and MCP access to knowledge"); this phase delivers the MCP half only. The planner should add them to REQUIREMENTS.md (v1.1, new "MCP" group), keep `API-01` as the parent note ("MCP half delivered by Phase 24, REST half deferred"), and add them to the traceability table as Phase 24.

| ID | Description | Research Support |
|----|-------------|------------------|
| MCP-01 | A remote HTTP MCP endpoint answers only to the bearer token of an active Admin carrying at least one MCP ability; a Partner, guest, expired or revoked token gets 401; the four abilities `knowledge:read`, `knowledge:write`, `crm:read`, `crm:write` exist in the token screen; each tool is reachable only with its own ability; reads and writes are rate limited per token with the existing limiters | Standard Stack (laravel/mcp), Pattern 1 (route + per-tool ability), Pitfalls 1, 2, 9; Validation rows MCP-01 |
| MCP-02 | An Admin's MCP client can search knowledge (query + kind/tag/folder/client/project filters, pages of 20), list recent knowledge, list the folder tree and knowledge tags with visible-only counts, and read any article kind as the canonical export plus version metadata; sensitive, archived and sub-pages of archived hubs are never returned and answer "not found" | Pattern 2 (scoped builder + `sensitive=false`), Pitfalls 3, 4, 10, 11 |
| MCP-03 | An Admin's MCP client can create and update general articles, incident hubs (with their structured rows), incident sub-pages and retrospectives through `SaveArticle` and the existing kind Actions; a stale version/redaction number, a secret-guard finding (ambiguous too) or invalid input is refused with a Czech message; sensitive can be set, never cleared; sharing is never set or shown; create is idempotent by key | Pattern 3 (kind routing), Findings F3, F4, F5; Pitfalls 5, 6 |
| MCP-04 | An Admin's MCP client can create knowledge tags (case- and diacritics-insensitive uniqueness, duplicate returns the existing tag) and attach them through article create/update | Finding F3, F7; Pitfall 7 |
| MCP-05 | An Admin's MCP client can read clients, projects and tasks with exactly the fields of the REST lookups; archived clients/projects are not returned; malformed and unknown references give the same Czech not-found | Pattern 4 (shared lookup queries), Finding F6 |
| MCP-06 | An Admin's MCP client can create and update tasks and add internal comments through `CreateTask`, `UpdateTask`, `AddTaskComment`; comments are always internal; create task/comment is idempotent by key; billing and board-visibility fields are not reachable | Pattern 5, Findings F8, F9; Pitfalls 8, 12 |
| MCP-07 | Every MCP write is logged to the activity log with source `mcp` and metadata only (never a title, body, tag name or comment text); tool errors never contain a sensitive value or reveal a hidden article | Finding F10; Pitfall 13 |
| MCP-08 | The endpoint and every tool are declared in the Partner permission matrix and proven by forged-token, missing-ability, sensitive and other-client canary tests; the Partner audit suite stays green | Validation Architecture; Pitfall 14 |
</phase_requirements>

## Project Constraints (from CLAUDE.md)

Source: `.claude/CLAUDE.md` (project) and the user's global CLAUDE.md. [VERIFIED: file read this session]

- Repository hygiene: fictional data only (`example.com`, company ID `12345678`, `/Users/example/`); no real values in code, tests, fixtures, `.planning/` or commit messages. Secret-guard test fixtures are assembled at runtime from fragments (use `Tests\Support\SecretFixtures`). Run `git status`, `git diff --staged`, `scripts/check-sensitive.sh` before every commit; never bypass the lefthook hook.
- Everything under `.planning/` is English; user-facing application text is Czech in `lang/cs`; tool/parameter descriptions for the AI client are English (D-05).
- Worktrees: in a worktree write code and tests and run only cheap checks (Pint, static analysis where it needs no DB). Do not run migrations in a worktree. Final suite and migrations run after the merge, in DDEV: `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency` (do not use `pest --parallel`). The Audit suite is a separate script (`composer partner-audit` = `vendor/bin/pest --testsuite=Audit`).
- Security constraints: Partner never sees measured time, rates, prices or finance, nor another client's data, enforced by Policies and global scopes; UUID v7 keys; DB-level constraints; numbering gap-free; PHP 8.5, Laravel/Filament stable, PostgreSQL; all dependencies AGPL-compatible and free.
- Do not write Notion content or links into `.planning/` or docs (user memory).
- GSD enforcement: file edits happen through a GSD workflow.

## Summary

The MCP half of `API-01` is mostly a thin protocol adapter over code that already exists. The first-party package `laravel/mcp` v1.3.0 (MIT, requires PHP ^8.2 and `illuminate/*` ^12.41.1|^13.0) resolves cleanly in this project: a Composer dry-run in DDEV (PHP 8.5.13, Laravel 13.43.0) shows exactly one new package to install and no transitive additions [VERIFIED: `ddev exec composer require laravel/mcp --dry-run`, repo left unchanged]. It implements the current MCP revision 2026-07-28 (stateless, one POST endpoint, per-request `_meta`, `Mcp-Method`/`Mcp-Name` headers, no sessions) and the legacy `initialize` handshake for 2025-11-25, 2025-06-18 and 2025-03-26 [VERIFIED: package source `ProtocolVersion.php`, `Server.php`, `HttpTransport.php`; CITED: modelcontextprotocol.io spec 2026-07-28 Streamable HTTP page]. Its official docs recommend plain Sanctum bearer tokens over Passport/OAuth unless an OAuth-only client is a hard requirement [CITED: laravel.com/docs/13.x/mcp]. Hand-written JSON-RPC is not worth it.

Reuse is real but several decisions in CONTEXT.md need small adjustments once the code is read (section "Findings that adjust CONTEXT"). The important ones: a single MCP endpoint cannot be split into "one route group per ability", so abilities must be enforced per tool (with a structural audit test); `EnsureIdempotency` cannot be reused as middleware because MCP tool failures are HTTP 200 and the JSON-RPC id changes on every retry, so the idempotency key must be a tool argument backed by the existing `IdempotencyStore`; tags cannot be attached to sub-pages or retrospectives through `SaveArticle` (it refuses a classification for those kinds); an update needs the redaction number as well as the version; the incident structured rows have no single create action; `ArticleMarkdownExport` reads archived articles, so MCP must pre-filter; and `FolderTree` counts include sensitive articles, so D-27 needs its own count.

The Partner audit infrastructure only discovers `api/v1/` routes, and `Mcp::web()` also registers unauthenticated GET and DELETE closures, so the registration must be wrapped in a route group carrying `auth:sanctum`, otherwise `RouteAuditTest` fails. A dedicated MCP section in `PartnerMatrix` plus a new audit test are required.

**Primary recommendation:** Install `laravel/mcp ^1.3`; register one `Mcp::web('/mcp', KokpitServer::class)` inside a `Route::middleware(['auth:sanctum', 'ability:<all four>', ThrottleMcpCalls])` group in `routes/ai.php`; implement ~19 thin tools in `app/Mcp/Tools/{Knowledge,Crm}` that each declare one required ability (hidden from `tools/list` and refused at call time without it) and delegate to `SaveArticle`, the kind Actions, `KnowledgeSearch::within()`, `ArticleMarkdownExport`, `CreateTask`/`UpdateTask`/`AddTaskComment`; add `ActivitySourceLabel::Mcp` with a migration for the CHECK constraint; prove isolation with a new MCP audit and canary test set.

## Architectural Responsibility Map

| Capability | Primary Tier | Secondary Tier | Rationale |
|------------|-------------|----------------|-----------|
| MCP protocol, JSON-RPC, tool listing, schemas | API / Backend (`laravel/mcp` server) | — | Server-side transport inside the Laravel app; no browser tier involved |
| Bearer authentication, Admin-only token, Partner 401 | API / Backend (Sanctum guard + `ApiServiceProvider` callback) | — | Single choke point already refuses non-Admin owners for every sanctum route |
| Ability enforcement (`knowledge:*`, `crm:*`) | API / Backend (route any-of gate + per-tool check) | — | A single endpoint serves all tools, so the tool is the unit of authorisation |
| Rate limiting (api-read / api-write per token) | API / Backend (middleware over existing limiters) | — | D-17 reuses the named limiters |
| Visibility, sensitivity, archive, Partner isolation | Database / Storage (global `PartnerScope` + added predicates) | API / Backend (Policies) | Same scoped Eloquent builder as the panel (D-13); MCP only adds `sensitive = false` |
| Article write rules (guard, version, stale check, tags) | API / Backend (`SaveArticle` and kind Actions) | Database (triggers, CHECKs) | One write path; MCP must not write columns itself (Arch seam test) |
| Canonical article text | API / Backend (`ArticleMarkdownExport`) | — | Single source of truth (D-07) |
| Search and listing | Database (PostgreSQL FTS + trigram) | API / Backend (`KnowledgeSearch`) | Existing query object takes a pre-scoped builder |
| Task and comment writes | API / Backend (`CreateTask`, `UpdateTask`, `AddTaskComment`) | Database (gap-free numbering) | Same Actions as the panel (D-28) |
| Idempotency | Database (`api_idempotency_keys` unique index) | API / Backend (`IdempotencyStore`) | Atomic claim already implemented |
| Activity log channel | API / Backend (middleware label) + Database CHECK | — | `activity_log.source` has a CHECK constraint |
| Czech user-facing errors | API / Backend (`lang/cs`) | — | D-20 |

## Standard Stack

### Core
| Library | Version | Purpose | Why Standard |
|---------|---------|---------|--------------|
| laravel/mcp | ^1.3 (v1.3.0, 2026-11-23) | MCP server: Streamable HTTP endpoint, tool registry, JSON schema, test helpers | First-party Laravel package (maintainer Taylor Otwell), MIT, supports Laravel 13 and MCP 2026-07-28; resolves with no extra dependencies [VERIFIED: Packagist metadata + dry-run] |
| laravel/sanctum | v4.5.0 (installed) | Bearer token auth; `ability`/`abilities` middleware (aliases already registered in `bootstrap/app.php`) | Already the REST API credential [VERIFIED: composer.lock] |
| laravel/framework | v13.43.0 (installed) | Bundles `illuminate/json-schema` (tool input schemas) and `Validator` | `laravel/mcp` needs `illuminate/json-schema ^12.41.1\|^13.0`, satisfied by the framework replace [VERIFIED: composer.lock, vendor path `Illuminate/JsonSchema`] |
| pestphp/pest | v5.3.7 (installed) | Tests; `laravel/mcp` ships `Server::tool(...)` test helpers with Pest | Existing suite [VERIFIED: composer.lock] |

### Supporting
| Library | Version | Purpose | When to Use |
|---------|---------|---------|-------------|
| symfony/yaml | v8.1.11 (installed) | Front matter of the canonical export (already used by `ArticleMarkdownExport`) | Not touched by MCP; listed because `laravel/mcp` requires `^7.4\|^8.0`, satisfied |
| spatie/laravel-tags | 4.12.0 (installed) | Knowledge tags (`TagType::Knowledge`) | `create_tag` and counts |
| spatie/laravel-activitylog | 5.1.5 (installed) | Activity rows with `source` | Writes logged through the existing wrapper |

### Alternatives Considered
| Instead of | Could Use | Tradeoff |
|------------|-----------|----------|
| laravel/mcp | Hand-written JSON-RPC controller | Would have to track two protocol eras (2026-07-28 stateless metadata/headers and the legacy `initialize` flow), origin validation, header mirroring and SSE; no benefit, since D-05 needs only tools |
| laravel/mcp | Third-party MCP packages | Unneeded risk (supply chain), no Laravel 13 first-party guarantee |
| Sanctum bearer | Passport OAuth via `Mcp::oauthRoutes()` | Deferred by the owner (D-02); also advertising OAuth discovery can make Claude Code ignore a configured static header [CITED: GitHub issue linked from Claude Code MCP docs search result]; do not call `Mcp::oauthRoutes()` |

**Installation:**
```bash
ddev exec composer require laravel/mcp:^1.3
# routes/ai.php is loaded automatically by the package provider; create it by hand (do not publish stubs we do not use)
```

**Version verification:** `laravel/mcp` v1.3.0 published 2026-11-23, 64.3M total downloads, 13.4M/month, repository `github.com/laravel/mcp` [VERIFIED: packagist.org/packages/laravel/mcp.json]. `composer check-licenses` (MIT is on the allowlist, `scripts/check-licenses.php` `ALLOWED_LICENCES`) must still pass in CI.

## Package Legitimacy Audit

| Package | Registry | Age | Downloads | Source Repo | Verdict | Disposition |
|---------|----------|-----|-----------|-------------|---------|-------------|
| laravel/mcp | Packagist | ~16 months (first release 2025-08-13) | 64.3M total, 13.4M/month | github.com/laravel/mcp | Not machine-checked: `gsd-tools package-legitimacy check` accepts only `npm\|pypi\|crates` | Approved on documentation evidence; planner adds one cheap `checkpoint:human-verify` before the first `composer require` (confirm vendor `laravel`, MIT, no `scripts` in the package `composer.json`) |

**Packages removed due to [SLOP] verdict:** none
**Packages flagged as suspicious [SUS]:** none. The package appears in the official Laravel documentation [CITED: laravel.com/docs/13.x/mcp]; the `scripts` block of its `composer.json` holds dev tooling only (testbench, pint, rector), and Composer does not run dependency scripts in a consuming project (checked in a scratch copy of v1.3.0).

## Architecture Patterns

### System Architecture Diagram

```
MCP client (AI assistant)  --HTTPS POST /mcp  (Authorization: Bearer <sanctum token>,
        |                                       MCP-Protocol-Version, Mcp-Method, Mcp-Name)
        v
[ Origin check ] -> 403 if Origin present and not APP_URL/localhost/mcp.allowed_origins (package middleware)
        v
[ auth:sanctum ] --guest / revoked / expired / Partner / deactivated--> 401 JSON (+ WWW-Authenticate)
        v           (ApiServiceProvider callback refuses non-Admin owners)
[ ability: any of knowledge:read|knowledge:write|crm:read|crm:write ] --none--> 403
        v
[ LabelMcpActivitySource ]  (activity source = mcp, token id in context)
        v
[ ThrottleMcpCalls ]  -> api-write bucket for write tools, api-read bucket otherwise -> 429
        v
[ laravel/mcp Server (KokpitServer) ]  JSON-RPC: tools/list | tools/call
        |                     tools/list: only tools whose required ability the token holds
        v
[ Tool::handle ]  validate args (Validator) -> ability re-check -> idempotency claim (create tools)
        |
        +-- knowledge reads --> KnowledgeSearch::within(scoped builder + sensitive=false) / ArticleMarkdownExport
        |                       (global PartnerScope + SoftDeletes already applied by the model)
        +-- knowledge writes -> SaveArticle::create/createOfKind/update | AddIncidentPage | CreateRetrospective
        |                       | ChangeIncident*::add | UpdateIncidentDetails
        |                       (secret guard, stale check, version row, activity row inside)
        +-- CRM reads -------> shared lookup queries (same builders as REST lookups) + REST resources
        +-- CRM writes ------> CreateTask / UpdateTask / AddTaskComment (internal=true)
        v
[ domain exception -> Czech Response::error ]  |  [ success -> Response::structured + text ]
        v
JSON-RPC result, HTTP 200 (isError true for tool failures), 400 for protocol errors
```

### Recommended Project Structure
```
routes/ai.php                         # Route::middleware([...])->group(fn () => Mcp::web('/mcp', KokpitServer::class))
app/Mcp/Servers/KokpitServer.php      # tools list, capabilities = tools only, pagination 50, instructions (English)
app/Mcp/Tools/Knowledge/              # SearchKnowledge, GetArticle, ListRecent, ListFoldersAndTags,
                                      # CreateArticle, CreateIncident, AddIncidentPage, OpenRetrospective,
                                      # UpdateArticle, CreateTag
app/Mcp/Tools/Crm/                    # ListClients, GetClient, ListProjects, GetProject, ListTasks, GetTask,
                                      # CreateTask, UpdateTask, AddTaskComment
app/Mcp/Support/                      # KokpitTool (abstract: requiredAbility(), isWrite(), shouldRegister, ability re-check),
                                      # ToolErrors (domain exception -> Czech Response::error),
                                      # IdempotentToolCall (wraps IdempotencyStore), ArticleReader (scoped lookup),
                                      # PlainSnippet, McpLimits
app/Http/Middleware/                  # LabelMcpActivitySource, ThrottleMcpCalls
app/Domain/Api/Lookups/               # ClientLookup / ProjectLookup / TaskLookup base builders shared by REST controllers and MCP
lang/cs/mcp.php                       # Czech tool error texts
config/kokpit.php                     # 'mcp' => ['max_article_bytes' => 512000, 'page_size' => 20]
database/migrations/..._add_mcp_to_activity_log_source_check.php
tests/Feature/Mcp/, tests/Isolation/ or tests/Audit/McpAccessTest.php, tests/Support/McpHttp.php
```

### Pattern 1: One endpoint, authorisation per tool

**What:** `Mcp::web()` registers three routes on the same URI: POST (the server) plus GET and DELETE closures that answer 405, and they carry only the origin middleware. Wrap the registration in a route group so every method inherits the credential check.
**When to use:** Always; it is what keeps `RouteAuditTest` (every route has `auth:sanctum` or a `RouteRules` entry) green.
**Why not "one group per ability":** MCP clients talk to one URL; the tool is the authorisation unit. Replace the route-group guarantee with (a) a route-level any-of ability gate and (b) a per-tool required ability with a structural walk test, like `tests/Isolation/ApiAccessTest.php` does for `/api/v1`.
**Example:**
```php
// routes/ai.php  (loaded by the laravel/mcp provider via Route::group([], base_path('routes/ai.php')))
// Source: pattern from laravel.com/docs/13.x/mcp ("Sanctum") adapted; middleware names from bootstrap/app.php aliases
use App\Http\Middleware\LabelMcpActivitySource;
use App\Http\Middleware\ThrottleMcpCalls;
use App\Mcp\Servers\KokpitServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

Route::middleware([
    'auth:sanctum',
    'ability:knowledge:read,knowledge:write,crm:read,crm:write', // any of (CheckForAnyAbility)
    LabelMcpActivitySource::class,
    ThrottleMcpCalls::class,                                      // picks api-write or api-read by tool name
])->group(static function (): void {
    Mcp::web('/mcp', KokpitServer::class);
});
```
```php
// app/Mcp/Support/KokpitTool.php (sketch)
abstract class KokpitTool extends Tool
{
    abstract public static function requiredAbility(): ApiAbility;
    abstract public static function isWrite(): bool;

    public function shouldRegister(Request $request): bool   // hides the tool from tools/list AND tools/call
    {
        return $request->user()?->tokenCan(static::requiredAbility()->value) === true;
    }
    // handle() still re-checks tokenCan() first (defence in depth) and returns a Czech Response::error
}
```
`CallTool` resolves the tool from `$context->tools()`, which filters on `eligibleForRegistration()` (calls `shouldRegister`), so a tool the token cannot use is "not found" at call time as well [VERIFIED: package source `ServerContext::resolvePrimitives`, `Primitive::eligibleForRegistration`, `CallTool::handle`].

### Pattern 2: Visibility = the scoped builder plus one predicate

`KnowledgeSearch::within(Builder $scoped)` "only adds predicates to it" [VERIFIED: `app/Domain/Knowledge/Queries/KnowledgeSearch.php:93-101`]. Build the base as `KnowledgeArticle::query()->where('knowledge_articles.sensitive', false)` (the model's `PartnerScope` lets the Admin through and `SoftDeletes` drops archived rows) and call `search()` / `recent()`; the snippets are computed on the same builder, so a sensitive article can never surface through a snippet. For `get_article` pre-check with the same builder (`->whereKey($id)`, plus sub-page rule `whereHas('parent')` for kind `incident_page`) and only then call `ArticleMarkdownExport::handle()`, because the exporter itself uses `withTrashed()` and only refuses sensitive articles with `SensitiveArticleNotExportable` [VERIFIED: `ArticleMarkdownExport.php` handle()].

### Pattern 3: Writes route by the stored kind, never by client input

| Operation | Domain call | Notes |
|-----------|-------------|-------|
| create general | `SaveArticle::create($actor, ArticleInput, acknowledge: false)` | classification (folder, client, project, tags) allowed |
| create incident hub | `SaveArticle::createOfKind($actor, ArticleKindColumns::incident(IncidentDetails::from(...)), ArticleInput)`; then optional rows via `ChangeIncidentCauses::add`, `ChangeIncidentTimeline::add`, `ChangeIncidentActions::add`, `ChangeIncidentFollowUps::add` | folder refused for incidents; client/project/tags allowed; each row has its own guard (`IncidentEntryGuardRefused`) |
| add sub-page | `AddIncidentPage::handle($actor, $hub, $type, $title)` then `SaveArticle::update` for the body | page is created with an empty body; no classification |
| open retrospective | `CreateRetrospective::handle($actor, $project)` (get-or-create, one per project, fixed title) | idempotent by design |
| update general / hub | `SaveArticle::update($actor, $article, $input, $expectedVersion, $expectedRedactionNo)` | both numbers required |
| update sub-page | same, `classification` must be `null` | |
| update retrospective | compose body with `RetrospectiveSections::compose(['description','went_well','learned','do_better'])` then `SaveArticle::update` | the AI sends the four sections, never a raw body; invalid input is `InvalidRetrospectiveSection` |
| update incident metadata | `UpdateIncidentDetails::handle($actor, $hub, IncidentDetails::from(...))` | separate from the versioned text; writes no version |

`SaveArticle::update()` signature and the "no default" rule: `@param int $expectedVersion ... no default` and `@param int $expectedRedactionNo ... no default either` [VERIFIED: `SaveArticle.php:157-159`]; a test pins this (`KnowledgeSeamTest.php:867-879`). Partial updates: the MCP layer fills an omitted title/body from the stored row (an equal normalised title and body is a no-op, `SaveOutcome::Unchanged`) and fills an omitted classification part from the stored row, so a tags-only update does not wipe folder/client/project. A tags-only (classification-only) change returns `SaveOutcome::ClassificationChanged`: no new version, edit time untouched (resolves D-26's "planner to confirm") [VERIFIED: `SaveArticle.php` update() branch `ClassificationChanged`, `SaveOutcome.php`].

### Pattern 4: Shared lookup queries for CRM reads

The REST controllers build their queries inline (`Client::query()`, `Project::query()->selectable()`, tasks `whereIn('tasks.project_id', Project::query()->selectable()->select('projects.id'))`) and render through `ClientResource` (`id`, `name`), `ProjectResource` (`id, client_id, key, name, status, priority`), `TaskResource` (`id, project_id, reference, title, status, priority`). Extract those base builders into `App\Domain\Api\Lookups\*` used by both the REST controllers and the MCP tools, and call `Resource::make($model)->resolve()` for the output, so the two surfaces cannot diverge (D-23). Reference parsing stays in `ReferenceResolver` (`selectableClient/Project/Task`), which already returns null for malformed references, so unknown and malformed give the same Czech `api.errors.not_found` (D-24) [VERIFIED: `ReferenceResolver.php`, `lang/cs/api.php`].

### Pattern 5: Idempotency as a tool argument

`EnsureIdempotency` is an HTTP middleware keyed by `token + key`, hashing `method + path + body`, storing any 2xx response [VERIFIED: `app/Http/Middleware/EnsureIdempotency.php`]. It does not fit MCP (see Pitfall 5). Instead give create tools an optional `idempotency_key` argument (printable ASCII 1 to 255, same pattern as the middleware) and wrap the tool body with `IdempotencyStore::claim($tokenId, $key, $hash)` where `$hash = sha256(toolName + canonical JSON of the other arguments)`: `Replay` returns the stored result, `Mismatch` returns a Czech 422-style tool error, `InProgress` a "try again" error, `Claimed` runs the tool then `complete()` on success or `release()` on any failure. The store, table, TTL purge job and stale-lock takeover already exist.

### Anti-Patterns to Avoid
- **Writing article columns from MCP code:** `KnowledgeSeamTest` allows `body_md`, `version_no`, `redaction_no` writes only in reviewed files; use the Actions.
- **`DB::table`, `withoutGlobalScopes` in the MCP layer:** forbidden by `tests/Arch/QueryEscapeHatchTest.php` (allowlist is empty on purpose).
- **Rendering Markdown for task text:** `Str::markdown` / CommonMark converters are allowed only under `app/Domain/Knowledge/Support/` [VERIFIED: `KnowledgeSeamTest.php:483`]. Task descriptions and comments are sanitised HTML (`RichText`).
- **Exposing `Response::error` for unexpected exceptions:** the package replaces any exception message with "An internal server error occurred." (English) unless `app.debug`; always catch domain exceptions and map them.
- **Trusting `inputSchema`:** the server does not validate arguments against it [VERIFIED: `CallTool.php`, `ToolInvoker.php` contain no validation]; every tool validates with `$request->validate()`.

## Don't Hand-Roll

| Problem | Don't Build | Use Instead | Why |
|---------|-------------|-------------|-----|
| MCP transport, JSON-RPC, header/origin validation, tool schema, test client | Custom controller | `laravel/mcp` | Two protocol eras, header mirroring (`HeaderMismatch -32020`), origin checks |
| Knowledge visibility | A second visibility query | `KnowledgeArticle::query()` + `KnowledgeSearch::within()` | D-13; Partner scope and archive already in the model |
| Article text export | Own front matter | `ArticleMarkdownExport::handle()` | D-07, byte-for-byte body |
| Secret scanning | Own regexes | `SaveArticle` / `IncidentEntryGuard` (via the Actions) | Guard decision and rule keys already defined |
| Version and concurrency | Own version check | `SaveArticle::update($expectedVersion, $expectedRedactionNo)` | Row lock + `StaleArticle` |
| Retrospective body | Free Markdown body from the AI | `RetrospectiveSections::compose()` | Four fixed headings, fence and NUL checks |
| Idempotency storage | New table | `IdempotencyStore` + `api_idempotency_keys` | Atomic claim, TTL, stale-lock takeover, purge job |
| Rate limiting | New limiter | `RateLimiter::for('api-read'/'api-write')` via `ThrottleRequests` | D-17 |
| Task numbering, people rules, RichText cleaning | Own task writer | `CreateTask`, `UpdateTask`, `AddTaskComment` | KEY-N gap-free under concurrency |
| Lookup fields | New projection | `ClientResource`, `ProjectResource`, `TaskResource` | D-23 |
| Accent-insensitive compare for tags | PHP string tricks | `AccentInsensitiveSearch` / DB function `kokpit_search_text` | The one mechanism of the project |

**Key insight:** every dangerous behaviour of this phase (secret leaks, lost updates, Partner leaks, duplicate numbers) is already solved in an Action or scope. The MCP layer's job is argument validation, ability enforcement, exception-to-Czech mapping and output shaping; any logic beyond that is a defect magnet.

## Findings that adjust CONTEXT (read before planning)

| # | Finding | Evidence | Recommendation |
|---|---------|----------|----------------|
| F1 | "One route group per ability" (D-02, D-22, D-28) cannot hold for one MCP URL | `Mcp::web('/mcp', ...)` registers one POST route for all tools | One endpoint, route-level any-of `ability:` gate, per-tool required ability, tool hidden when absent, custom throttle middleware, and a structural walk test. Needs owner acknowledgement (Open Question 1). Fallback: two endpoints (`/mcp/knowledge`, `/mcp/crm`) |
| F2 | `EnsureIdempotency` does not fit MCP (D-12, D-31) | Tool failures are HTTP 200 with `isError: true`, so the middleware would store and replay failed results as successes; the body hash contains the JSON-RPC `id`, which changes on a retry | `idempotency_key` tool argument over `IdempotencyStore` (Pattern 5) |
| F3 | D-26 "tags for every kind" is not possible for two kinds | `ArticleKindColumns::assertClassificationFor` throws for sub-pages and retrospectives: `ArticleKind::IncidentPage, ArticleKind::Retrospective => throw new InvalidArgumentException('An incident sub-page or a retrospective takes no classification.')` [VERIFIED: `ArticleKindColumns.php:114`]; search filters match a sub-page "through its incident hub" (`KnowledgeSearch::applyFilters` docblock) | Tags (and client/project/folder) are writable on general articles and incident hubs only (hub: no folder); a sub-page's tags are its hub's; a retrospective takes none. Owner confirm (Open Question 2) |
| F4 | `get_article` metadata must include `redaction_no`, not only version (D-07) | `update()` requires both numbers with no default (`SaveArticle.php:157-159`) | Return `{article_id, kind, version, redaction_no}`; `update_article` requires `base_version` and `base_redaction_no` (no defaults) |
| F5 | Incident "rows created with the incident through the same domain action" (D-09) has no single action | Rows are four separate Actions (`ChangeIncidentCauses::add` etc.), hub metadata is `UpdateIncidentDetails`, sub-pages are `AddIncidentPage`, retrospective is `CreateRetrospective` | `create_incident` takes details plus optional arrays of rows and executes hub create then each `add` in one `DB::transaction`; row updates and removals are out of scope (not in D-09); metadata update via `update_article` incident fields |
| F6 | D-21 "filters by status" and D-23 "reuse REST lookups" disagree with the REST code | `ClientController::FILTERS = ['name']`, `ProjectController::FILTERS = ['name', 'client']`, `TaskController::FILTERS = ['name', 'project']`; the lookups sit in the `time:read` group; resources carry no description/dates | Offer `name`, `client`, `project` filters as in REST and add an MCP-side `status` filter (enum `ProjectStatus` values) only if the owner wants it (Open Question 3); keep `crm:read` for MCP only, REST stays `time:read` |
| F7 | D-27 counts: `FolderTree` counts include sensitive articles | `FolderTree::load()` counts "the active general articles per folder" with no sensitive predicate | New count (Eloquent, no `DB::table`) over `sensitive = false`; tag counts likewise; create a method `FolderTree::loadVisibleTo...` or a separate query class |
| F8 | `UpdateTask` accepts billing and board keys; no concurrency guard | `@phpstan-type TaskUpdateData` lists `billing_type, hourly_rate, fixed_price, estimate_hours, internal_note, hidden_on_board`; `UpdateTask::handle` only row-locks | MCP `update_task` allowlists `title, description, status, priority, start_date, due_date, assignee_id, requester_id, tags` (billing and `hidden_on_board` never reachable, D-23/finance rule); partial update (absent key keeps value) is the conflict mitigation; last write wins per key |
| F9 | Task text is sanitised HTML, Markdown rendering is arch-forbidden | `RichText::clean` (allowlist sanitiser, 100000 bytes); `KnowledgeSeamTest` renders-Markdown rule | Tool contract: plain text; a small `PlainTextToHtml` helper (escape, split paragraphs into `<p>`, line breaks into `<br>`) feeds the Action, which still cleans (Open Question 4) |
| F10 | D-19 "token identity" has no mechanism; `source` is CHECK-constrained | `ActivitySourceLabel` cases `web, console, job, webhook, api`; CHECK `source IN ('web', 'console', 'job', 'webhook', 'api')` [VERIFIED: `ActivitySourceLabel.php:17-23`, migration `2026_10_14_000200...:18`]; causer is the Admin, not the token | Add case `Mcp = 'mcp'`, `lang/cs/enums.php` label, a new migration replacing the CHECK; `LabelMcpActivitySource` mirrors `LabelApiActivitySource`; token identity: causer (the owning Admin) plus an optional token id in activity `properties` set in `KokpitLogActivityAction::beforeActivityLogged` (Open Question 5) |
| F11 | `ArticleMarkdownExport` reads archived articles | `->withTrashed()` in `handle()`; header says "An archived article exports (PD-23-16)" | Pre-check through the scoped builder (D-16) before exporting |
| F12 | Search snippets are escaped HTML with `<mark>` | `SearchHit::$snippet` is `HtmlString`; `SearchSnippet` wraps matches in mark tags | `PlainSnippet` helper: strip tags, decode entities; no highlight markers |
| F13 | Body ceiling (D-18) is effectively unreachable | `MAX_BODY_LENGTH = 100000` characters, equal to a DB CHECK [VERIFIED: `KnowledgeArticle.php:116`] | Make the ceiling a config value `kokpit.mcp.max_article_bytes = 512000` (100000 chars at 4 bytes plus front matter fits well below it); test by lowering it in config |
| F14 | Package defaults advertise resources and prompts (D-05) and paginate `tools/list` by 15 | `Server::$capabilities` has tools, resources, prompts; `defaultPaginationLength = 15` [VERIFIED: `Server.php`] | In `KokpitServer`: capabilities = tools only, drop `resources/*` and `prompts/*` from `$methods`, `public int $defaultPaginationLength = 50` so all ~19 tools arrive in one page |
| F15 | 401 must be JSON for `/mcp` | `bootstrap/app.php` `shouldRenderJsonWhen` is `$request->is('api/*') \|\| $request->expectsJson()`; `redirectGuestsTo` sends guests to the panel login | Add `\|\| $request->is('mcp')` so a client that lists `text/event-stream` first still gets JSON 401 |
| F16 | Phase 23 is code-complete but its verification is `human_needed` | `23-VERIFICATION.md` frontmatter `status: human_needed`; `ArticleMarkdownExport` exists in the tree | Not blocking; note in the plan that MCP depends on the Phase 23 export class only |

## Common Pitfalls

### Pitfall 1: Unauthenticated 405 routes break the route audit
**What goes wrong:** `Mcp::web()` also registers `GET /mcp` and `DELETE /mcp` closures with only `ValidateOrigin` [VERIFIED: `Registrar::web()`]. `RouteAuditTest` fails: "has no auth middleware and no RouteRules entry".
**How to avoid:** Register inside the `Route::middleware([...'auth:sanctum'...])->group()` (Pattern 1). A guest then gets 401 on every method.
**Warning signs:** RouteAuditTest names `GET /mcp`.

### Pitfall 2: Ability check only at the route
**What goes wrong:** A read-only token can call write tools because the route gate is any-of.
**How to avoid:** `shouldRegister()` plus a re-check in `handle()`; the walk test iterates `KokpitServer`'s tool classes and, for each, asserts hidden-from-list and refused-at-call with a token carrying every ability except the required one.

### Pitfall 3: Sensitive leak through a side channel
**What goes wrong:** Counts, snippets, `list_folders_and_tags`, error text or timing reveal a hidden article.
**How to avoid:** One shared base builder with `sensitive = false` everywhere; identical not-found message and code path for unknown, archived and sensitive ids; counts computed on the same builder; canary test seeds sensitive, archived, sub-page-of-archived-hub and other-kind canaries (`CanaryRegistry` already seeds sensitive/archived/incident/sub-page/retrospective per client).

### Pitfall 4: Archived export
`ArticleMarkdownExport` exports archived articles. Pre-check with the scoped builder; also hide a sub-page whose hub is archived (PD-22-2).

### Pitfall 5: Idempotency middleware on MCP
See F2. Also never store a failed tool result. Key scope is per token (store unique index `(token_id, key)`).

### Pitfall 6: Secret-guard exceptions are two different classes
`SaveArticle` throws `SecretGuardRefused`; the incident row Actions throw `IncidentEntryGuardRefused`. Both carry `findings` (rule + line, never text). Map both to one Czech message built from `knowledge.guard.finding` (`:rule — řádek :line`) and `knowledge.guard.rules.*` labels; never pass `acknowledge: true` (D-15). Also map `StaleArticle` (`currentVersion`, `redactionChanged`), `ModelNotFoundException`, `AuthorizationException`, `ValidationException` (already converted by the package into a message from the Czech Action text), `ArticleWriteFailed`, `InvalidRetrospectiveSection`, `InvalidArgumentException` from `ArticleClassification` (a caller error: validate before calling).

### Pitfall 7: Tag semantics differ between save and create_tag
`SaveArticle::syncKnowledgeTags` matches names case-insensitively only (`mb_strtolower`), tags have no unique index, and the code comment accepts a rare duplicate under parallel saves. D-25 wants case- and diacritics-insensitive uniqueness for `create_tag`. Implement a small `CreateKnowledgeTag` Action in the Knowledge domain (not in `app/Mcp`) that compares through the DB function `kokpit_search_text`, serialises with a transaction-scoped advisory lock (the retrospective idiom `pg_advisory_xact_lock(hashtextextended(...))`), and returns the existing tag. Tag names are stored in a JSON `name` column; confirm the comparison expression in a spike (see Assumption A6). Attach-through-save by a name that differs only by diacritics may still create a second tag; document, do not widen scope.

### Pitfall 8: Notifications and Partner effects from task writes
`TaskNotifier` runs for Admin writes as in the panel (D-29). `AddTaskComment` must be called with `internal: true`; the Action forces `internal` only for the Admin and never writes comments to the activity log. Do not expose `escalation`.

### Pitfall 9: Throttle ordering and bucket identity
`ApiServiceProvider::bucketKey` reads `$request->user()->currentAccessToken()`; the throttle middleware must run after `auth:sanctum`. Parse the JSON-RPC body defensively in `ThrottleMcpCalls` (an unparsable body falls back to the read bucket; the server answers the parse error).

### Pitfall 10: Search input forms
`SearchFilters::fromInput` takes UUIDs for tag/folder/client/project and enum strings for kind and silently drops invalid values; `SearchQuery::parse` caps text at 200 chars, 10 words. Expose these caps in the tool descriptions. An empty query on `search_knowledge` returns an empty paginator; point the AI to `list_recent`.

### Pitfall 11: Sub-pages in lists
`recent()` lists sub-pages only when the kind filter contains `incident_page` (`SearchFilters::listsSubPages`); keep the behaviour (Phase 22 PD-22-1).

### Pitfall 12: Ambiguous task fields
`UpdateTask` ignores a `null` priority/status/assignee (absent and null both keep the value); dates accept `null` to clear. Document in the tool description; the model of "omitted keeps, null clears" differs per field, so build the `$data` array only from keys the caller sent.

### Pitfall 13: Logging the request body
`laravel/mcp` calls `report($e)` for internal errors. Do not add request/response logging middleware; keep `app.debug` false in production (with debug on, exception messages reach the client). The `SaveArticle` DB-failure wrapper already hides bound text.

### Pitfall 14: Audit infrastructure only discovers `api/v1/`
`PartnerMatrix::apiEndpoints()` and `AccessMatrixTest`/`ApiAccessTest` walk URIs starting with `api/v1/`. `/mcp` is invisible to them, so add `PartnerMatrix::mcpEndpoint()` (declared data) and a new `tests/Audit/McpAccessTest.php`; do not rely on the existing walks to cover it.

### Pitfall 15: Origin validation surprises
The package rejects a request with an `Origin` header unless it is localhost, `config('app.url')` or in `mcp.allowed_origins` (config not published). CLI and server-side clients send no Origin and are unaffected; a browser-hosted client on another origin gets 403. Keep the default.

### Pitfall 16: Route caching
Production runs `php artisan optimize` (`zerops.yml`), which caches routes; the package registers closure routes and its provider skips `routes/ai.php` when routes are cached (it relies on the cache). Add a verification step: `php artisan route:cache && php artisan route:clear` in CI or a throwaway run after the merge (Assumption A1).

## Code Examples

### Tool skeleton with ability, validation and Czech error mapping
```php
// Source: laravel.com/docs/13.x/mcp (Tools, Validation, Responses) adapted to project rules
#[Name('get_article')]
#[Description('Read one knowledge article as canonical Markdown with YAML front matter. Returns not found for unknown, archived or sensitive articles.')]
#[IsReadOnly(true)]
final class GetArticle extends KokpitTool
{
    public static function requiredAbility(): ApiAbility { return ApiAbility::KnowledgeRead; }
    public static function isWrite(): bool { return false; }

    public function schema(JsonSchema $schema): array
    {
        return ['article_id' => $schema->string()->format('uuid')->description('Article UUID from search_knowledge or list_recent.')->required()];
    }

    public function handle(Request $request, ArticleReader $articles, ArticleMarkdownExport $export): Response
    {
        $this->assertAbility($request);                       // Czech Response::error when missing
        $id = $request->validate(['article_id' => ['required', 'uuid']])['article_id'];
        $article = $articles->visible($id);                   // scoped builder + sensitive=false (+ sub-page hub rule)
        if ($article === null) {
            return Response::error(__('mcp.errors.not_found'));
        }
        $text = $export->handle($request->user(), $id);
        if (strlen($text) > (int) config('kokpit.mcp.max_article_bytes')) {
            return Response::error(__('mcp.errors.article_too_large'));
        }
        return Response::make(Response::text($text))->withStructuredContent([
            'article_id' => $id, 'kind' => $article->kind->value,
            'version' => $article->version_no, 'redaction_no' => $article->redaction_no,
        ]);
    }
}
```

### Exception mapping (all Czech, no values)
```php
// Source: exception classes read in this session (SaveArticle, StaleArticle, SecretGuardRefused, IncidentEntryGuardRefused)
try { /* Action call */ }
catch (StaleArticle $e)            { return Response::error(__('mcp.errors.stale', ['version' => $e->currentVersion])); }
catch (SecretGuardRefused|IncidentEntryGuardRefused $e) { return Response::error(ToolErrors::guard($e)); } // rule label + line only
catch (ModelNotFoundException)      { return Response::error(__('mcp.errors.not_found')); }
```

### Plain-text snippet from the existing HtmlString
```php
$plain = html_entity_decode(strip_tags($hit->snippet->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
```

### Authenticated HTTP test (modern protocol era)
```php
// tests/Support/McpHttp.php builds the body; header values must match the body (HeaderMismatch -32020)
$response = $this->postJson('/mcp', [
    'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
    'params' => [
        'name' => 'get_article', 'arguments' => ['article_id' => $id],
        '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28',
                    'io.modelcontextprotocol/clientCapabilities' => (object) []],
    ],
], ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json, text/event-stream',
    'MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'tools/call', 'Mcp-Name' => 'get_article']);
```
(Spec: `MCP-Protocol-Version`, `Mcp-Method`, `Mcp-Name` required and validated against the body [CITED: modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http].)

## State of the Art

| Old Approach | Current Approach | When Changed | Impact |
|--------------|------------------|--------------|--------|
| Sessions (`Mcp-Session-Id`), GET stream, `initialize` handshake (2025-03-26 to 2025-11-25) | Stateless: every request carries `_meta` protocol version and capabilities plus `MCP-Protocol-Version`, `Mcp-Method`, `Mcp-Name` headers; no GET endpoint | Revision 2026-07-28 | `laravel/mcp` 1.3.0 serves the new era and keeps the legacy `initialize` flow for 2025-11-25, 2025-06-18, 2025-03-26 [VERIFIED: `ProtocolVersion::serverSupported()` / `initializeSupported()`]; no sessions to store, so no sticky state across workers |
| HTTP+SSE two-endpoint transport (2024-11-05) | Single Streamable HTTP endpoint | deprecated since 2025-03-26 | Not supported by the server; not needed |

**Deprecated/outdated:** the 2024-11-05 protocol version is not accepted by the legacy handshake (`initializeSupported()` lists 2025-11-25, 2025-06-18, 2025-03-26). Very old clients will fail; acceptable.

## Assumptions Log

| # | Claim | Section | Risk if Wrong |
|---|-------|---------|---------------|
| A1 | `php artisan route:cache` works with the package's closure routes on this app | Pitfall 16 | Deploy `optimize` fails; fix by serialisable-closure check or by registering the route differently. Verify once after the merge |
| A2 | `Sanctum::actingAs($admin, [abilities])` combined with `Server::tool(...)` exercises `shouldRegister`/`tokenCan` as the HTTP path does | Validation | Tool-level tests would not test abilities; keep the HTTP-level walk test as the authority |
| A3 | Clients other than Claude Code (for example hosted connectors that only support OAuth or no auth) accept a static bearer header | Summary | The owner may be unable to connect a given client until OAuth (deferred D-02). Claude Code static headers are documented [CITED: code.claude.com/docs/en/mcp] |
| A4 | `kokpit_search_text` can compare the JSON `tags.name` value (for example `name->>app_locale`) in an index-friendly way | Pitfall 7 | `create_tag` needs a different compare expression; low volume makes a sequential scan acceptable |
| A5 | Recording a token id in activity `properties` through `KokpitLogActivityAction` does not break `ActivityPresenter` or the activity allowlist architecture tests | Finding F10 | Drop the token id; keep source `mcp` plus causer |
| A6 | A body-size ceiling of 512000 bytes is a sensible value | Finding F13 | Pure tuning; config value |
| A7 | Owner accepts "plain text in, HTML out" for task description and comment arguments | Finding F9 | Task text formatting is limited; alternative is allowing a documented HTML subset |
| A8 | 19 tools in one `tools/list` page is acceptable for client context budgets | Finding F14 | Large descriptions cost client context; keep descriptions short |

## Open Questions (RESOLVED)

All seven questions were resolved by the owner on 2026-12-02, after this research; the planning decisions that record them are in 24-01-PLAN.md.

1. **Single endpoint with per-tool abilities instead of route groups per ability (F1).**
   - What we know: one URL, one POST route; Sanctum `ability:` accepts any-of; the package hides unauthorised tools.
   - What's unclear: whether the owner accepts the wording change of D-02/D-22/D-28.
   - Recommendation: accept; the walk test is the replacement guarantee. Fallback is two endpoints.
   - **RESOLVED (owner, 2026-12-02):** accepted. One `/mcp` endpoint with an any-of `ability:` gate, the ability enforced per tool (`shouldRegister` plus a check in `handle`), one tool registry per ability area and a structural walk test. Recorded as PD-24-1.
2. **D-26 for sub-pages and retrospectives (F3).** Recommendation: tags on general articles and hubs only; sub-page inherits the hub; retrospective none.
   - **RESOLVED (owner, 2026-12-02):** accepted as recommended. Recorded as PD-24-9.
3. **Status filters (F6).** Recommendation: add `status` filter on `list_projects` and `list_tasks` (MCP-only, enum values), keep REST untouched; or drop from D-21.
   - **RESOLVED (owner, 2026-12-02):** accepted: an MCP-only `status` filter on list_projects and list_tasks; the REST API is unchanged. Recorded as PD-24-11.
4. **Task description input format (F9).** Recommendation: plain text, converted to safe paragraphs.
   - **RESOLVED (owner, 2026-12-02):** accepted: plain text in for task descriptions and comments. Recorded as PD-24-12.
5. **Token identity in the log (F10).** Recommendation: source `mcp` + causer; add `token_id` property only if the allowlist test and presenter tolerate it.
   - **RESOLVED (owner, 2026-12-02):** accepted; the condition was checked during planning (ActivityPresenter renders `attribute_changes` only and never reads properties; ActivityAllowlistTest checks model attributes only), so `token_id` is added to the properties of rows written under source `mcp`. Recorded as PD-24-8.
6. **`get_task` shows no description or dates (D-23 says reuse REST fields).** An AI that edits a description cannot read it first. Recommendation: keep D-23 as written; if the owner wants description, add it as an MCP-only field after a Partner-matrix review.
   - **RESOLVED (owner, 2026-12-02):** accepted: get_task returns the REST TaskResource fields only. Recorded as PD-24-11 (and PD-24-12 for the consequence on UpdateTaskDescription).
7. **Incident hub metadata on update.** D-09 lists create and update for every kind; `UpdateIncidentDetails` exists. Recommendation: `update_article` accepts optional incident fields (`occurred_at`, `occurred_timezone`, `severity`, `incident_status`, `affected_system`) for hubs only; no row updates.
   - **RESOLVED (owner, 2026-12-02):** hub metadata through update_article for hubs only, as recommended (PD-24-10). The "no row updates" part was overruled by a later owner decision of the same day: incident cause, timeline, action and follow-up rows can be added, changed and removed on an existing hub through the ChangeIncident* Actions (tools add_incident_row, update_incident_row, remove_incident_row) and are readable as structured rows of get_article. Recorded as PD-24-13 and PD-24-19.

## Environment Availability

| Dependency | Required By | Available | Version | Fallback |
|------------|------------|-----------|---------|----------|
| DDEV | Tests, Composer | yes | v1.25.6 | none needed |
| PHP in DDEV | Runtime | yes | 8.5.13 | host PHP 8.6.0 is not used |
| Composer | `laravel/mcp` install | yes | 2.11.3 | none |
| PostgreSQL (DDEV) | Tests, migration | yes (DDEV service) | project default | none |
| `laravel/mcp` v1.3.0 | Phase core | resolvable | 1 package to install, 0 transitive | none |
| Node / npx | Optional manual smoke test with MCP Inspector (`php artisan mcp:inspector mcp`) | yes | v24.22.1 | skip |
| `gitleaks`, lefthook | Commit hygiene | assumed present (project tooling) | — | — |

**Missing dependencies with no fallback:** none.
**Missing dependencies with fallback:** none. Nothing was installed in the repository during this research (dry-run only; `git status` clean for `composer.json` and `composer.lock`).

## Validation Architecture

Nyquist validation is enabled (`workflow.nyquist_validation: true`).

### Test Framework
| Property | Value |
|----------|-------|
| Framework | Pest v5.3.7 on PHPUnit; `laravel/mcp` test helpers (`KokpitServer::tool(...)`, `assertOk`, `assertSee`, `assertHasErrors`, `assertNotRegistered`, `assertStructuredContent*`) [VERIFIED: package `TestResponse.php`] |
| Config file | `phpunit.xml` (suites Unit, Feature, Arch, Isolation, Audit, Concurrency), `tests/Pest.php` (Feature/Isolation/Audit use `RefreshDatabase`) |
| Quick run command | `ddev exec vendor/bin/pest tests/Feature/Mcp` (after the merge into the HEAD branch, per CLAUDE.md) |
| Full suite command | `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency` plus `ddev exec vendor/bin/pest --testsuite=Audit` (Audit is a separate script, `composer partner-audit`) |
| Static analysis / style | `vendor/bin/phpstan analyse` (level 8, paths `app`, `routes`), `vendor/bin/pint --test` |

### Phase Requirements → Test Map
| Req ID | Behavior | Test Type | Automated Command | File Exists? |
|--------|----------|-----------|-------------------|-------------|
| MCP-01 | Guest, malformed, revoked, expired, deactivated-Admin and Partner tokens get 401 JSON on POST, GET, DELETE `/mcp` (no Accept header too) | audit | `pest tests/Audit/McpAccessTest.php` | Wave 0 |
| MCP-01 | Token with only `knowledge:read` sees no write tools in `tools/list` and `tools/call` of a write tool is refused; same for `crm:*`; structural walk over every tool class (ability constant present, read tools `isReadOnly`) | audit | same file | Wave 0 |
| MCP-01 | `ApiAbility` has the four new cases, token screen offers them, `IssueApiToken` accepts them, Czech labels and descriptions exist | feature | `pest tests/Feature/Api/IssueApiTokenTest.php tests/Feature/Api/ApiTokenScreenTest.php` | exists, extend |
| MCP-01 | Write tool calls consume the `api-write` bucket, reads the `api-read` bucket, 429 with Czech text | feature | `pest tests/Feature/Mcp/McpRateLimitTest.php` | Wave 0 |
| MCP-02 | search/list_recent return only visible, non-sensitive, non-archived hits; pages of 20; filters; plain snippets; sensitive canary absent from results, snippets and counts | feature | `pest tests/Feature/Mcp/KnowledgeReadToolsTest.php` | Wave 0 |
| MCP-02 | `get_article` returns the exact `ArticleMarkdownExport` text byte for byte for all four kinds plus `version`/`redaction_no`; sensitive, archived, sub-page-of-archived-hub, unknown, malformed id give the same not-found | feature | same | Wave 0 |
| MCP-02 | `list_folders_and_tags` counts exclude sensitive and archived | feature | same | Wave 0 |
| MCP-03 | create/update via each kind; stale version and stale redaction refused; ambiguous and blocking secret refused with rule and line but no value; no `acknowledge` path; sensitive can be set, never cleared; `client_visible` never in any result and withdrawal rule intact; incident rows created; retrospective sections composed | feature | `pest tests/Feature/Mcp/KnowledgeWriteToolsTest.php` | Wave 0 |
| MCP-03 | idempotent replay, mismatch and in-progress for `create_article` | feature + concurrency | `pest tests/Feature/Mcp/McpIdempotencyTest.php`, `tests/Concurrency/McpIdempotencyConcurrencyTest.php` | Wave 0 |
| MCP-04 | `create_tag` returns the existing tag for case/diacritics variants; client tags never listed or attached; attach/detach via update; tag-only update gives no new version | feature | `pest tests/Feature/Mcp/KnowledgeTagToolsTest.php` | Wave 0 |
| MCP-05 | CRM reads return exactly the REST resource keys; archived excluded; unknown and malformed give the same Czech 404 text; an assertion that no key outside the REST allow-list appears | feature | `pest tests/Feature/Mcp/CrmReadToolsTest.php` | Wave 0 |
| MCP-06 | `create_task` KEY-N allocation, concurrent creates stay gap-free; `update_task` ignores billing/hidden keys; `add_task_comment` is always internal, no Partner notification, no activity row | feature + concurrency | `pest tests/Feature/Mcp/TaskWriteToolsTest.php`, `tests/Concurrency/McpTaskNumberingTest.php` | Wave 0 |
| MCP-07 | Writes produce activity rows with `source = mcp`, metadata only (assert neither title, body, tag name nor comment text appears in `properties`); CHECK constraint accepts `mcp`; tool errors contain no canary value | feature | `pest tests/Feature/Mcp/McpActivityTest.php` | Wave 0 |
| MCP-08 | `PartnerMatrix::mcpEndpoint()` completeness (route and every tool declared, no extras); Partner token with every ability, wrong-client canaries, sensitive canary and forged-id calls leak nothing; RouteAuditTest and AccessMatrixTest stay green | audit | `pest --testsuite=Audit` | Wave 0 |
| MCP-all | Arch rules: MCP code names no `DB::table`, no `withoutGlobalScopes`, writes no guarded article column, calls no Markdown renderer; every tool extends `KokpitTool` and is registered in `KokpitServer` | arch | `pest tests/Arch/McpSeamTest.php` | Wave 0 |

### Sampling Rate
- **Per task commit:** Pint and static analysis in the worktree; targeted `pest tests/Feature/Mcp/<file>` after the merge.
- **Per wave merge:** full Feature + Arch + Isolation + Concurrency suite and the Audit suite in DDEV.
- **Phase gate:** full suite and Audit green, `composer check-licenses`, a one-off `route:cache` check, and a manual smoke test with MCP Inspector or Claude Code before `/gsd-verify-work`.

### Wave 0 Gaps
- [ ] `tests/Support/McpHttp.php` - JSON-RPC body and header builder for both protocol eras
- [ ] `tests/Feature/Mcp/*.php` - files listed above
- [ ] `tests/Audit/McpAccessTest.php` and `PartnerMatrix::mcpEndpoint()` data
- [ ] `tests/Arch/McpSeamTest.php`
- [ ] `tests/Concurrency/McpIdempotencyConcurrencyTest.php` (model on `IdempotencyConcurrencyTest.php`)
- [ ] Framework install: `composer require laravel/mcp:^1.3`; migration for the activity CHECK; `ApiAbility` cases and lang keys

## Security Domain

`security_enforcement` is enabled; ASVS level 1.

### Applicable ASVS Categories

| ASVS Category | Applies | Standard Control |
|---------------|---------|-----------------|
| V2 Authentication | yes | Sanctum bearer token, owner must be an active Admin (`ApiServiceProvider` callback); no OAuth discovery advertised |
| V3 Session Management | no | Stateless endpoint, outside the `web` group, no cookies; Sanctum `stateful` is empty |
| V4 Access Control | yes | Per-tool ability, Admin-only, `PartnerScope` + `sensitive = false`, Policies inside Actions, Partner matrix |
| V5 Input Validation | yes | `$request->validate()` per tool (the server does not enforce `inputSchema`), UUID checks, enum checks, existing `ArticleInput`/`ArticleClassification`/`TaskInput` rules, `SearchQuery::parse` caps |
| V6 Cryptography | no | Tokens are Sanctum hashes; no new crypto |
| V7 Error handling and logging | yes | Czech non-revealing errors, metadata-only activity rows, no body logging, `app.debug` off |
| V8 Data protection | yes | Sensitive articles never leave the server; secret guard on every write; no secrets in errors |
| V13 API | yes | Rate limits per token, origin validation, bounded responses, idempotency |

### Known Threat Patterns for this stack

| Pattern | STRIDE | Standard Mitigation |
|---------|--------|---------------------|
| Partner or low-ability token calls MCP | Elevation of privilege | 401 from the guard callback, per-tool ability, walk test |
| Existence oracle for sensitive or archived articles | Information disclosure | Same not-found message and path for unknown, malformed, archived, sensitive; counts over visible rows only |
| Prompt injection stored in article text and returned to the AI client | Tampering (client side) | Return the canonical export as data; tool descriptions state that article text is untrusted content; MCP never executes it. Cannot be fully mitigated server-side |
| Secret written into knowledge by an AI | Information disclosure | `SaveArticle` and `IncidentEntryGuard` refuse ambiguous and blocking findings; no override |
| Lost update overwriting the panel edit | Tampering | `expectedVersion` + `expectedRedactionNo`, stale refusal |
| Mass assignment via task update (billing, hidden flag) | Tampering / Elevation | Explicit allow-list of task keys in the tool |
| Replay or duplicate creation on retry | Tampering | `idempotency_key` over `IdempotencyStore`, per token |
| DNS rebinding / cross-origin browser calls | Spoofing | Package `ValidateOrigin`, bearer only, no cookies |
| Rate abuse and oversized responses | DoS | `api-read`/`api-write` buckets, page size 20, body ceiling, `SearchQuery` caps |
| HTML injection through task text | XSS | `RichText::clean` inside the Actions, plain-text input helper |
| Hostile text in tool output breaking JSON-RPC framing | Tampering | Package serialises with `json_encode`; no hand-built JSON |

## Sources

### Primary (HIGH confidence)
- Repository files read this session: `routes/api.php`, `bootstrap/app.php`, `app/Providers/ApiServiceProvider.php`, `app/Domain/Identity/ApiAbility.php`, `app/Domain/Identity/Actions/IssueApiToken.php`, `app/Filament/Resources/ApiTokenResource/Pages/ListApiTokens.php`, `app/Http/Middleware/EnsureIdempotency.php`, `app/Domain/Api/Idempotency/*`, `app/Domain/Api/ReferenceResolver.php`, `app/Http/Controllers/Api/V1/{Client,Project,Task}Controller.php`, `app/Http/Resources/Api/V1/*`, `app/Domain/Knowledge/Actions/{SaveArticle,ArticleInput,ArticleClassification,ArticleKindColumns,AddIncidentPage,CreateRetrospective,IncidentDetails,UpdateIncidentDetails,ChangeIncident*,IncidentEntryGuard}.php`, `app/Domain/Knowledge/Export/ArticleMarkdownExport.php`, `app/Domain/Knowledge/Queries/{KnowledgeSearch,SearchQuery,SearchFilters,SearchHit,FolderTree}.php`, `app/Domain/Knowledge/Models/KnowledgeArticle.php`, `app/Domain/Tasks/Actions/{CreateTask,UpdateTask,AddTaskComment,UpdateTaskDescription}.php`, `app/Domain/Audit/*`, `tests/Audit/*`, `tests/Arch/*`, `tests/Support/{PartnerMatrix,RouteRules}.php`, `config/kokpit.php`, `zerops.yml`, `composer.json`, `composer.lock`
- laravel/mcp v1.3.0 source (scratch copy of the GitHub release tarball): `Server.php`, `Registrar.php`, `McpServiceProvider.php`, `Server/Methods/CallTool.php`, `Server/ToolInvoker.php`, `Server/Methods/Concerns/InteractsWithResponses.php`, `Server/Transport/HttpTransport.php`, `Server/Middleware/*`, `Enums/ProtocolVersion.php`, `Server/Testing/*`, `config/mcp.php`
- `ddev exec composer require laravel/mcp --dry-run` (resolution result)
- https://packagist.org/packages/laravel/mcp.json (metadata, downloads, requirements)
- https://laravel.com/docs/13.x/mcp (server, tools, annotations, validation, Sanctum, testing)
- https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http (transport, headers, origin, backward compatibility)

### Secondary (MEDIUM confidence)
- https://code.claude.com/docs/en/mcp (static `Authorization` header for remote HTTP servers; OAuth-discovery caveat from the linked GitHub issues)

### Tertiary (LOW confidence)
- None used for decisions.

## Metadata

**Confidence breakdown:**
- Standard stack: HIGH - package resolved by dry-run, source read, official docs consulted
- Architecture: HIGH for reuse points (all read in code); MEDIUM for client compatibility (only Claude Code checked)
- Pitfalls: HIGH - each tied to a file or test read this session; A1 and A4 flagged as unverified

**Research date:** 2026-12-02
**Valid until:** 2026-12-30 (laravel/mcp is moving quickly: v1.2.1 on 2026-11-17 and v1.3.0 on 2026-11-23; re-check the version and the protocol era before implementation if planning slips)
