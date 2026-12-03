# Phase 24: Knowledge Center MCP Server - Context

**Gathered:** 2026-12-02
**Status:** Ready for planning

<domain>
## Phase Boundary

A remote MCP server, served by the Kokpit Laravel application over HTTP, through which an MCP client (an AI assistant) can **search and read** knowledge center articles and **create and update** them, under the same visibility, sensitivity, secret-guard, versioning and Partner-isolation rules as the web panel. Admin only.

**Scope amendment (owner decision, 2026-12-02):** the ROADMAP goal of Phase 24 says "search and read". The owner extended it during discuss-phase to **create and update** of every article kind (no file or image upload). The ROADMAP goal and `Requirements: TBD` for Phase 24 must be amended to match, and the planner must define requirement IDs (the v2 line `API-01` in REQUIREMENTS.md covers "REST API and MCP"; this phase delivers only the MCP part, and the REST API for knowledge stays deferred).

**Second scope addition (owner decision, 2026-12-02):** the MCP server also **reads clients, projects and tasks**, because knowledge work refers to them (article client and project links). **Third scope addition (same day):** it can also **create and update tasks and write comments on tasks**.

Out of this phase: writing clients or projects over MCP, task move, archive, restore, escalation, checklist and timer over MCP, a REST API for knowledge, Partner access through MCP, sharing a article with a client through MCP, image/file upload or download, version history, archive and restore, deletion, MCP resources and prompts, OAuth.

</domain>

<decisions>
## Implementation Decisions

### Transport and authentication
- **D-01:** Transport is a **remote HTTP MCP endpoint inside the same Laravel application** (Streamable HTTP, for example under `/mcp`). No stdio / artisan transport. Same deploy, same database, same scopes. — **Reversibility:** costly — clients are configured with the URL and a second transport would need its own security tests.
- **D-02:** Authentication is a **Sanctum bearer token of an active Admin** with new ability **`knowledge:read`** (reads) and separate ability **`knowledge:write`** (create and update). It follows the REST API pattern in `routes/api.php`: one route group per ability, `auth:sanctum` + `abilities:` + a throttle, no route without a credential check, ability check and limit. OAuth 2.1 is deferred.
  - **Amendment 2026-12-02 (quick 261202-ueo):** by owner decision, OAuth 2.1 through Laravel Passport replaces the Sanctum bearer token for `/mcp`; an approved connection gets all four tool areas through the one scope `mcp:use`. The REST API stays on Sanctum.
- **D-03:** **Partner never connects.** A Partner token is refused with 401 by the token guard, exactly like the finance routes. The MCP endpoint is declared Admin-only in the Partner permission matrix (`tests/Support`, `PartnerMatrix`, `RouteRules`) in the same pull request, and the Partner audit stays green.
- **D-04:** Tokens are issued through the **existing token management**; the only change is that `knowledge:read` and `knowledge:write` appear in the ability choice (`App\Domain\Identity\ApiAbility`). No new screen. (Planner: verify where the Admin creates API tokens today and add the abilities there.)

### Tools
- **D-05:** The server exposes **tools only**, no MCP resources and no prompts. Tool descriptions and parameter descriptions for the AI client are in English.
- **D-06:** Read tools: **`search_knowledge`** (the same search as the panel, Phase 22: query, filters kind / tag / folder / client / project, classic pages of 20, one snippet per result, same ranking), **`get_article`**, **`list_folders_and_tags`** (folder tree and knowledge tags, so a client can filter without guessing names), **`list_recent`** (recently changed knowledge, the equivalent of the empty-query listing in Phase 22 D-15).
- **D-07:** `get_article` returns the **canonical export of Phase 23** (the `ArticleMarkdownExport` class: YAML front matter plus the original Markdown body, byte for byte). One source of truth with Copy as Markdown for AI; the MCP layer never builds a second format. Beside the text it may add structured metadata (id, kind, version) so a client can call update with the right version.
- **D-08:** **All article kinds** are readable: general article, incident hub, incident sub-page, retrospective. The export rules of Phase 23 D-15 apply as they are (structured incident rows and the retrospective time overview are not merged in).
- **D-09:** Write tools: **create** and **update** for every kind (general article, incident hub with sub-pages, retrospective). No upload of files or images, no delete, no archive or restore. Incident structured rows (causes, timeline, actions, follow-ups) are created with the incident through the same domain action as the panel (planner to confirm the exact input shape against Phase 21).
- **D-10:** Writes go through the **same save action as the panel (`SaveArticle`)**, so the secret guard, the version row, the optimistic concurrency check and the activity log apply unchanged. `update` requires the **base version** the client read; a stale version is rejected with a notice instead of overwriting (Phase 18 KB-08). No new write path may exist beside `SaveArticle`.
- **D-11:** Create may set **client and project links** like the panel. **The share switch (`client_visible`) is never set or visible to MCP**; the automatic withdrawal of sharing when the link changes (Phase 23 D-04) applies unchanged. Marking an article **sensitive** is allowed through MCP; clearing the mark is not.
- **D-12:** Create honours an optional **idempotency key** like the REST create routes (`EnsureIdempotency`), so a retried call does not create a duplicate. The planner decides how the key travels in an MCP call (tool argument or header).

### Visibility and sensitivity
- **D-13:** MCP shares **one scope with the panel** (same Policies and global scope as Phase 22 D-17): the search and listing queries only add predicates to an already scoped builder. No separate visibility code for MCP.
- **D-14:** **Sensitive articles are hidden everywhere through MCP as "not found"**: absent from `search_knowledge` and `list_recent`, and `get_article` and `update` answer not found. Existence is never revealed, in line with the export (Phase 23 D-17, D-18). This follows the principle that sensitive content never leaves the server toward an AI client.
  - **Amendment (2026-12-03, owner decision, quick 261203-n0y):** sensitive content (a sensitive article or incident, or a sub-page of a live sensitive incident) stays out of search_knowledge, list_recent and every count and is never read or written over MCP. A request that names it by id (get_article, update_article, add_incident_page, add_incident_row, update_incident_row, remove_incident_row) now answers the fixed Czech message mcp.errors.sensitive instead of not found: ask the administrator to open it in Kokpit, choose Copy as Markdown for AI, confirm the warning and paste the text into the conversation. No field is revealed. Unknown, malformed and archived ids (an archived sensitive article and a sub-page of an archived hub included) keep the one not-found answer; open_retrospective is unchanged.
- **D-15:** A secret-guard finding on a write: an **unambiguous secret is refused**; an **ambiguous finding is also refused** and the article is not saved. There is **no override over MCP**; the Admin saves it in the panel where the explicit acknowledgment exists. The refusal message names the rule and the line, never the value.
- **D-16:** MCP never returns **archived** articles (Phase 22 D-02), **version history**, or **images**. `kokpit-attachment:<uuid>` references stay in the body unchanged and are not resolved.

### Limits, audit and errors
- **D-17:** Rate limits **reuse `throttle:api-read` and `throttle:api-write`** per token. No new limiter.
- **D-18:** `search_knowledge` and `list_recent` page by **20** like the panel (Phase 22 D-11). `get_article` returns the **whole body with no truncation** (the export must stay byte for byte); a body above a fixed ceiling is answered with an error, never a shortened text. The ceiling value is the planner's call.
- **D-19:** The **activity log records writes** (create, update) like the panel, with the channel marked as MCP and the token identity, and **metadata only, never a title or a body**. Reads are not logged.
- **D-20:** Tool errors (not found, secret guard, version conflict, rate limit, invalid input) are **Czech messages from `lang/cs`** and never contain a sensitive value or reveal a hidden article. Tool and parameter descriptions for the AI client remain English (D-05).
  - **Amendment (2026-12-03, quick 261203-n0y):** the sensitive message of the D-14 amendment is the one deliberate exception to not revealing a hidden article; it names no value or field.

### Clients, projects and tasks (read; tasks also write)
- **D-21:** MCP offers read tools **`list_clients`, `get_client`, `list_projects`, `get_project`, `list_tasks`, `get_task`**. Filters follow the REST lookups (projects by client and status, tasks by project and status). Archived clients and projects are not returned. Clients and projects have **no write tool**; the task write tools are D-28 to D-31.
- **D-22:** Reads sit behind a **new ability `crm:read`**, separate from `knowledge:read` and `knowledge:write`, in their own route group with `auth:sanctum` + `abilities:` + `throttle:api-read`. A token for knowledge alone cannot read CRM data and the reverse.
- **D-23:** Results **reuse the REST lookup resources and fields** of `/api/v1` (`ClientController`, `ProjectController`, `TaskController` and their resources), with no new projection, so the two surfaces cannot diverge. Any field the REST lookups hide (rates, prices, finance, contacts as personal data) stays hidden over MCP; the planner must confirm this field by field. Admin only, Partner token refused 401 (D-03), and the new routes and tools are declared in the Partner matrix.
- **D-24:** The read tools return the same **Czech not-found message** for unknown and malformed references as the REST lookups (D-20).

- **D-28:** Write tools **`create_task`** and **`update_task`**, plus **`add_task_comment`**, sit behind a **new ability `crm:write`** (route group with `auth:sanctum`, `abilities:crm:write`, `throttle:api-write`). Task writes call the existing Actions **`CreateTask`**, **`UpdateTask`** (and **`UpdateTaskDescription`** where it applies) and **`AddTaskComment`**, so the KEY-N numbering (gap-free under concurrency), RichText cleaning, project and people rules, subtasks, task tags, validation errors and policies behave exactly as in the panel. No second write path. No move, archive, restore, escalation, checklist toggle or timer over MCP.
- **D-29:** The acting user is the **Admin who owns the token**, so the author, the requester or assignee defaults and the notifications are those of an Admin in the panel (`TaskNotifier` runs normally).
- **D-30:** A comment written over MCP is **always internal** (`is_internal = true`, never an escalation): the Partner never sees it and receives no notification. The tool has no argument to change that. Comments are append-only, as in the panel; no edit or delete.
- **D-31:** `create_task` and `add_task_comment` honour an **idempotency key** like D-12, so a retry creates neither a duplicate task nor a duplicate comment. `update_task` follows the Action's own conflict rules (planner to check whether UpdateTask has a concurrency guard and, if not, whether MCP needs an expected-state argument). Tool errors are Czech, `lang/cs` (D-20). Activity log: writes of tasks are logged as the panel logs them with channel MCP; comments are never written to the activity log (as `AddTaskComment` states).

### Tags
- **D-25:** MCP offers a write tool **`create_tag`** for **knowledge tags only** (`TagType::Knowledge`; client tags are never listed, created or attached). The name is unique ignoring case and diacritics, so a duplicate request returns the existing tag instead of a second one. It sits behind `knowledge:write`. **No rename and no delete** over MCP (and none exist in the panel, Phase 19 D-04).
- **D-26:** Tags are **attached and detached through create and update of the article** (`SaveArticle`), for every kind (general article, incident hub, sub-page, retrospective), sharing the one tag list. The save writes the version and the activity log as in the panel; the log holds metadata only, never tag names beyond what the panel logs. A tag change that is the only change follows the panel's rule for whether it creates a version (planner to confirm in Phase 19).
- **D-27:** `list_folders_and_tags` returns the folder tree and the knowledge tags **with a count of articles**, counted only over articles the viewer may see (sensitive and archived are not counted), so a client can find an existing tag before creating one and the count reveals nothing about hidden articles.

### Claude's Discretion
- MCP implementation package versus hand-written JSON-RPC (for example the first-party `laravel/mcp`), subject to AGPL compatibility and the Laravel version; research to decide.
- Exact tool names, argument names, JSON schemas and the structure of tool results.
- Pagination mechanics (page number or cursor), the body-size ceiling value, how the idempotency key is carried, the exact input shape for incident structured rows.
- Where the MCP code lives (suggested: `app/Domain/Knowledge/` actions reused, a thin `app/Mcp/` or `app/Http/Mcp/` layer).

</decisions>

<canonical_refs>
## Canonical References

**Downstream agents MUST read these before planning or implementing.**

### Roadmap and requirements
- `.planning/ROADMAP.md` — Phase 24 entry (goal to be amended per the scope amendment above) and Phases 18 to 23 for the rules MCP reuses
- `.planning/REQUIREMENTS.md` — `API-01` (v2, REST API and MCP), `SEC-*`, `SHARE-04`, `AI-01`, `KB-08`, `VER-01`
- `.planning/PROJECT.md` — constraints (Partner isolation by Policies and global scopes, UUID v7, fictional data only)

### Prior phase decisions this phase builds on
- `.planning/phases/22-knowledge-search/22-CONTEXT.md` — D-02 (no archived), D-05 to D-08 (matching and ranking), D-09 to D-11 (result shape, snippets, pages of 20), D-14 (filters), D-15 (empty query lists recent), D-17 (one shared scope)
- `.planning/phases/23-client-sharing-and-ai-export/23-CONTEXT.md` — D-04 (automatic withdrawal of sharing), D-12 to D-15 (canonical export), D-17 and D-18 (sensitive and non-Admin are 404), D-19 (Partner audit canaries)
- `.planning/phases/18-knowledge-articles-and-secret-guard/` — `SaveArticle`, secret guard, version row, concurrency check, activity log metadata only
- `.planning/phases/21-incidents-and-retrospectives/` — incident hub, sub-pages, structured rows, retrospectives (input shape for create)
- `.planning/phases/12-*/` — Partner permission matrix and audit (`PartnerMatrix`, `RouteRules`), decision that a guest without `Accept` gets a JSON 401 on `/api`

### Existing API pattern
- `app/Domain/Tasks/Actions/CreateTask.php`, `UpdateTask.php`, `AddTaskComment.php`, `app/Domain/Tasks/TaskInput.php`, `TaskPeople.php` — the task write path reused by D-28
- `app/Http/Controllers/Api/V1/ClientController.php`, `ProjectController.php`, `TaskController.php` and their resources — the lookup fields reused by D-21 to D-23
- `routes/api.php` — group-per-ability pattern, `auth:sanctum`, `abilities:`, throttles, `EnsureIdempotency`
- `app/Domain/Identity/ApiAbility.php` — ability enum to extend
- `config/sanctum.php`, `ApiServiceProvider` — token guard and Partner token refusal

External: the MCP specification (Streamable HTTP transport, tool definitions) — research to cite the current revision.

</canonical_refs>

<code_context>
## Existing Code Insights

### Reusable Assets
- `SaveArticle` and the secret guard (Phase 18): the only write path; MCP create and update call it.
- `ArticleMarkdownExport` (Phase 23): the output of `get_article`.
- Knowledge search query and the shared Partner / knowledge scope (Phase 22): `search_knowledge` and `list_recent`.
- `EnsureIdempotency` middleware and the `api-read` / `api-write` limiters from the REST API.
- `ApiAbility` enum and the Admin token management.

### Established Patterns
- One route group per ability with credential, ability and throttle middleware; no route outside a group.
- Czech user-facing text in `lang/cs`; activity log stores metadata only; fictional fixtures only, secret-guard fixtures assembled at runtime from fragments.
- Every new route and surface is declared in the Partner permission matrix in the same pull request.

### Integration Points
- A new route group for the MCP endpoint (probably in `routes/api.php` or a new routes file registered in `bootstrap/app.php`) and a new `knowledge:read` / `knowledge:write` ability.
- No `laravel/mcp` package is in `composer.json` today (`laravel/sanctum` ^4.3 is). Package choice is a research item.
- Partner matrix and audit gain an MCP entry and forged-token cases (Partner token, read-only token calling write tools, sensitive and other-client canaries).

</code_context>

<specifics>
## Specific Ideas

- The owner wants the AI client to be able to **write knowledge back**, not only read it, including all article kinds, but never files or images and never client sharing.
- Safety posture: reads shaped like the export (sensitive hidden), writes funnelled through the existing save action so no guard can be bypassed over MCP.

</specifics>

<deferred>
## Deferred Ideas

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

</deferred>

---

*Phase: 24-Knowledge Center MCP Server*
*Context gathered: 2026-12-02*
