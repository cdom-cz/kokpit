---
phase: 24-knowledge-center-mcp-server
verified: 2026-12-02T13:00:00Z
status: gaps_found
score: 8/9 must-haves verified
covered_files:
  - ".planning/phases/24-knowledge-center-mcp-server/24-01-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-01-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-02-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-02-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-03-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-03-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-04-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-04-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-05-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-05-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-06-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-06-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-07-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-07-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-08-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-08-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-09-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-09-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-10-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-10-SUMMARY.md"
  - "app/Domain/Audit/ActivitySourceLabel.php"
  - "app/Domain/Audit/KokpitLogActivityAction.php"
  - "app/Domain/Identity/ApiAbility.php"
  - "app/Domain/Knowledge/Actions/CreateKnowledgeTag.php"
  - "app/Domain/Knowledge/Queries/ArticleImages.php"
  - "app/Domain/Knowledge/Queries/FolderTree.php"
  - "app/Domain/Knowledge/Queries/KnowledgeSearch.php"
  - "app/Domain/Knowledge/Queries/KnowledgeTagCounts.php"
  - "app/Domain/Knowledge/Queries/SearchFilters.php"
  - "app/Domain/Knowledge/Queries/SearchHeadlines.php"
  - "app/Domain/Knowledge/Queries/SearchHit.php"
  - "app/Domain/Knowledge/Queries/SearchQuery.php"
  - "app/Http/Middleware/LabelMcpActivitySource.php"
  - "app/Http/Middleware/ThrottleMcpCalls.php"
  - "app/Mcp/Servers/KokpitServer.php"
  - "app/Mcp/Support/ArticleReader.php"
  - "app/Mcp/Support/ArticleWriteInput.php"
  - "app/Mcp/Support/IdempotentToolCall.php"
  - "app/Mcp/Support/IncidentRows.php"
  - "app/Mcp/Support/KnowledgeHits.php"
  - "app/Mcp/Support/KokpitTool.php"
  - "app/Mcp/Support/LookupPage.php"
  - "app/Mcp/Support/PlainTextToHtml.php"
  - "app/Mcp/Support/ToolErrors.php"
  - "app/Mcp/Tools/Crm/AddTaskCommentTool.php"
  - "app/Mcp/Tools/Crm/CreateTaskTool.php"
  - "app/Mcp/Tools/Crm/CrmReadTools.php"
  - "app/Mcp/Tools/Crm/CrmWriteTools.php"
  - "app/Mcp/Tools/Crm/GetClientTool.php"
  - "app/Mcp/Tools/Crm/GetProjectTool.php"
  - "app/Mcp/Tools/Crm/GetTaskTool.php"
  - "app/Mcp/Tools/Crm/ListClientsTool.php"
  - "app/Mcp/Tools/Crm/ListProjectsTool.php"
  - "app/Mcp/Tools/Crm/ListTasksTool.php"
  - "app/Mcp/Tools/Crm/UpdateTaskTool.php"
  - "app/Mcp/Tools/Knowledge/AddIncidentPageTool.php"
  - "app/Mcp/Tools/Knowledge/AddIncidentRowTool.php"
  - "app/Mcp/Tools/Knowledge/CreateArticleTool.php"
  - "app/Mcp/Tools/Knowledge/CreateIncidentTool.php"
  - "app/Mcp/Tools/Knowledge/CreateTagTool.php"
  - "app/Mcp/Tools/Knowledge/GetArticleTool.php"
  - "app/Mcp/Tools/Knowledge/IncidentWriteTools.php"
  - "app/Mcp/Tools/Knowledge/KnowledgeReadTools.php"
  - "app/Mcp/Tools/Knowledge/KnowledgeWriteTools.php"
  - "app/Mcp/Tools/Knowledge/ListFoldersAndTagsTool.php"
  - "app/Mcp/Tools/Knowledge/ListRecentTool.php"
  - "app/Mcp/Tools/Knowledge/OpenRetrospectiveTool.php"
  - "app/Mcp/Tools/Knowledge/PageRetrospectiveWriteTools.php"
  - "app/Mcp/Tools/Knowledge/RemoveIncidentRowTool.php"
  - "app/Mcp/Tools/Knowledge/SearchKnowledgeTool.php"
  - "app/Mcp/Tools/Knowledge/UpdateArticleTool.php"
  - "app/Mcp/Tools/Knowledge/UpdateIncidentRowTool.php"
  - "bootstrap/app.php"
  - "composer.json"
  - "config/kokpit.php"
  - "database/migrations/2026_12_02_000100_add_mcp_to_activity_log_source_check.php"
  - "lang/cs/mcp.php"
  - "routes/ai.php"
  - "tests/Arch/McpSeamTest.php"
  - "tests/Audit/McpAccessTest.php"
  - "tests/Audit/McpCanaryAuditTest.php"
  - "tests/Concurrency/McpIdempotencyConcurrencyTest.php"
  - "tests/Concurrency/mcp-idempotency-worker.php"
  - "tests/Feature/Mcp/CreateArticleToolTest.php"
  - "tests/Feature/Mcp/CrmReadToolsTest.php"
  - "tests/Feature/Mcp/GetArticleToolTest.php"
  - "tests/Feature/Mcp/IncidentToolsTest.php"
  - "tests/Feature/Mcp/KnowledgeReadToolsTest.php"
  - "tests/Feature/Mcp/KnowledgeTagToolsTest.php"
  - "tests/Feature/Mcp/McpServerTest.php"
  - "tests/Feature/Mcp/McpWriteChannelTest.php"
  - "tests/Feature/Mcp/PageRetrospectiveToolsTest.php"
  - "tests/Feature/Mcp/TaskWriteToolsTest.php"
  - "tests/Feature/Mcp/ToolErrorsTest.php"
  - "tests/Feature/Mcp/UpdateArticleToolTest.php"
  - "tests/Support/McpHttp.php"
covered_digest: "v4:sha256:33297af27785bcc3b9b868cffdbe04a8a5eb0cd9b9311d41ed3306111222596f"
behavior_unverified: 0
overrides_applied: 0
gaps:
  - truth: "Sensitive articles are hidden everywhere through MCP as not found; their existence is never revealed (D-14, phase goal 'sensitive articles are never exposed')"
    status: failed
    reason: "open_retrospective answers not found only for a project whose live retrospective is sensitive. The project itself resolves for the same token (get_project, list_projects), and every other project answers success (or creates a retrospective). A client can walk the project list and learn exactly which projects hold a sensitive retrospective. The plan's own threat T-24-42 calls this an 'existence oracle' (severity high, mitigate) and the chosen mitigation (same text) does not remove the differential. Content, title and id are not leaked; the leaked bit is existence. (Review finding WR-02, confirmed by reading the code.)"
    artifacts:
      - path: "app/Mcp/Tools/Knowledge/OpenRetrospectiveTool.php"
        issue: "Lines 76-88: after CreateRetrospective::handle, `if ($article->sensitive) return ToolErrors::notFound();` while the project resolved. Not indistinguishable from the success path for other projects."
      - path: "tests/Feature/Mcp/PageRetrospectiveToolsTest.php"
        issue: "Test at line 339 asserts the not-found answer for a sensitive retrospective, so it encodes the oracle instead of catching it."
    missing:
      - "Make the sensitive-retrospective answer indistinguishable from the answer for every project that has no retrospective problem, or refuse for a resolvable project with a neutral text that is documented as revealing only what the Admin already controls (owner decision), or look the live retrospective up through ArticleReader::base() first and return a created:false shape without an id."
      - "Run CreateRetrospective only after the visibility decision, so the call does no work for a project that holds a hidden retrospective."
      - "Adjust the test at PageRetrospectiveToolsTest.php:339 to the chosen contract."
deferred: []
advisory: []
---

# Phase 24: Knowledge Center MCP Server Verification Report

**Phase Goal:** An Admin's MCP client can search, read, create and update knowledge articles of every kind (general, incident, sub-page, retrospective) and create and attach knowledge tags, and can read clients, projects and tasks, create and update tasks and write internal comments on them, through a remote HTTP MCP server with Sanctum token abilities (`knowledge:read`, `knowledge:write`, `crm:read`, `crm:write`), bound to the same visibility, sensitivity, secret-guard, versioning and Partner-isolation rules as the web panel; sensitive articles are never exposed, sharing is never set, no files or images are handled
**Verified:** 2026-12-02T13:00:00Z
**Status:** gaps_found
**Re-verification:** No, initial verification

## Goal Achievement

The ROADMAP entry for Phase 24 defines no numbered success criteria, and no PLAN frontmatter `must_haves` list reduces scope. The must-haves are therefore the eight requirements MCP-01 to MCP-08 (REQUIREMENTS.md) plus the goal clause "sensitive articles are never exposed" (decision D-14, kept as its own truth because it is the one that fails).

### Observable Truths

| #   | Truth | Status | Evidence |
| --- | ----- | ------ | -------- |
| 1 | MCP-01: `/mcp` answers only the bearer token of an active Admin with at least one of the four abilities; guest, malformed, revoked, expired, deactivated-Admin and Partner tokens get 401; the four abilities are issuable; each tool is listed and callable only with its own ability; per-token read and write limiters | VERIFIED | `routes/ai.php` wraps `Mcp::web('/mcp', KokpitServer::class)` in `auth:sanctum` + `ability:` any-of the four values + `LabelMcpActivitySource` + `ThrottleMcpCalls`. `ddev exec php artisan route:list --path=mcp -v` shows GET, DELETE and POST all with `Authenticate:sanctum`, `CheckForAnyAbility:knowledge:read,knowledge:write,crm:read,crm:write`, the label and the throttle middleware. `ApiAbility` holds the four cases. `KokpitTool::shouldRegister()` and `handle()` both check `tokenCan(requiredAbility())`. `ThrottleMcpCalls` maps a `tools/call` of a write tool to `api-write`, everything else to `api-read`. Tests: `McpAccessTest` (401 on every refused token state on GET, POST, DELETE; 403 without MCP ability; Partner 401 per ability; each ability lists exactly its tools; refused call changes nothing), `McpServerTest`, `McpWriteChannelTest` ("rate limits per call"). Orchestrator full suite green. |
| 2 | MCP-02: search (query, kind, tag, folder, client, project filters, pages of 20, plain snippet), recent list, folder tree and tag counts of visible articles only, `get_article` as the canonical export with version and redaction number, hub rows beside it; sensitive, archived and sub-pages of sensitive or archived hubs never returned, counted or snippeted | VERIFIED | `ArticleReader::base()` is the one visibility base (sensitive = false; a sub-page only under a live non-sensitive hub, via `whereHas('parent', ...)`); search, recent, folder counts and tag counts clone it (confirmed independently in 24-REVIEW.md, no top-level `orWhere` escapes the predicate). `KokpitServer` registers `search_knowledge`, `list_recent`, `list_folders_and_tags`, `get_article` in `KnowledgeReadTools`. Tests: `KnowledgeReadToolsTest`, `GetArticleToolTest` (20 cases incl. sub-page of sensitive hub, archived hub, malformed id), `McpCanaryAuditTest` (exact visible counts, no hidden needle in any raw response). |
| 3 | MCP-03: create and update general articles, incident hubs with rows (create, add, change, remove), sub-pages and retrospectives through SaveArticle and the existing Actions; stale version / redaction number, any secret-guard finding and invalid input refused in Czech naming no value; sensitive set but never cleared; sharing never set or shown; creates idempotent by key | VERIFIED (with advisory, see WR-01/WR-03) | `CreateArticleTool` calls `SaveArticle::create(..., acknowledge: false)`; `McpSeamTest` forbids any acknowledge other than literal false, forbids the share-flag column name anywhere in `app/Mcp`, forbids direct column writes and raw DB calls. `ArticleWriteInput::forUpdate` takes `base_version` and `base_redaction_no`, `mark_sensitive` only marks. Incident tools in `IncidentWriteTools` and `PageRetrospectiveWriteTools` (22 tools in six registries, asserted by `McpAccessTest`). `IdempotentToolCall` rides the REST `IdempotencyStore`; `McpIdempotencyConcurrencyTest` runs 8 real processes with one key and asserts exactly one article. Tests: `CreateArticleToolTest`, `UpdateArticleToolTest`, `IncidentToolsTest`, `PageRetrospectiveToolsTest`, `ToolErrorsTest` (every exception class mapped to the exact Czech text, never the exception message). |
| 4 | MCP-04: knowledge tags created (unique ignoring case and diacritics; duplicate returns existing) and attached or detached through create and update on general articles and hubs; client tags never listed, created or attached | VERIFIED (with advisory, see WR-05, IN-01) | `CreateKnowledgeTag::handle` (advisory lock, accent-insensitive compare, returns existing with `created: false`); `CreateKnowledgeTag::canonicalNames` maps given names to stored spelling. `update_article` with an explicit empty list detaches all. Test: `KnowledgeTagToolsTest`. Caveat: `tags: null` is silently treated as "keep" although the schema says nullable (WR-05, contract mismatch, not a must-have break because detaching with `[]` works). |
| 5 | MCP-05: list and read clients, projects and tasks with exactly the REST lookup fields, filters name/client/project/status; archived clients and projects and their tasks not returned; malformed and unknown references give the same Czech not-found | VERIFIED | The six tools in `CrmReadTools` render through the REST resources (`TaskResource` etc.), so no rate, price or contact field exists. `ListTasksTool` starts from `Project::query()->selectable()`, so archived projects and children of archived clients are excluded; unknown project reference narrows to an empty list; `ToolErrors::notFound()` is the single text. Test: `CrmReadToolsTest`, plus the CRM canaries of `McpCanaryAuditTest` (archived client, project and task). |
| 6 | MCP-06: create and update tasks and add comments through CreateTask, UpdateTask, AddTaskComment; comments always internal; task creates and comments idempotent by key; billing values and board-hidden flag never reachable | VERIFIED (with advisory, see WR-04) | `UpdateTaskTool` allowlists `title, description, status, priority, start_date, due_date, assignee_id, requester_id, tags` and calls `UpdateTask`; no billing or hide-on-board field exists in any schema. `McpSeamTest` asserts the task comment call passes `internal: true`, `escalation: false` as literals. Idempotency through `IdempotentToolCall`. Test: `TaskWriteToolsTest`. Caveat: description is a blind full replacement by owner-accepted decision PD-24-12 (WR-04), documented in the tool description. |
| 7 | MCP-07: every MCP write logged with source `mcp`, token owner as causer and the token id, metadata only; tool errors Czech and never contain a sensitive value or reveal a hidden article | VERIFIED | Migration `2026_12_02_000100_add_mcp_to_activity_log_source_check` extends the CHECK with `mcp`; `LabelMcpActivitySource` sets the label from the execution context only; `KokpitLogActivityAction` adds the token key for source `mcp`. `ToolErrors::from()` maps known exceptions to Czech text and reports unknown throwables with a generic answer. Tests: `McpWriteChannelTest` ("activity rows of an MCP request"), `ToolErrorsTest`, canary scan of every error response in `McpCanaryAuditTest`. |
| 8 | MCP-08: endpoint and every tool declared Admin-only in the Partner permission matrix and proven by forged-token, missing-ability, sensitive, archived and other-client canary tests; Partner audit stays green | VERIFIED | `McpAccessTest` asserts the matrix declares the endpoint and all 22 tools without a problem, walks the route table (methods, guard, gate, label, limit), walks the registered tools against the matrix (ability and write flag), and proves 401 for Partner tokens of each ability. `McpCanaryAuditTest` seeds two clients' canaries and hidden rows, runs every read tool, aims every write tool at hidden rows (not found, row hash unchanged) and repeats one call per tool with a Partner token (401). Orchestrator: Audit suite 782 passed. |
| 9 | Sensitive articles are hidden everywhere through MCP as not found, and their existence is never revealed (D-14; goal clause "sensitive articles are never exposed") | FAILED | Every read, `update_article`, the incident row tools and `add_incident_page` answer one not-found for sensitive targets (verified by `ArticleReader` and the canary audit). `open_retrospective` does not: see Gaps. |

**Score:** 8/9 truths verified (0 present, behavior-unverified)

### Review Warnings Versus Must-Haves

| Finding | Contradicts a must-have? | Assessment |
| ------- | ------------------------ | ---------- |
| WR-01 idempotency exactly-once in the stale-lock (120 s) and post-commit-failure windows | No (MCP-03 asks "idempotent by key"; concurrency of retries is proven with 8 real processes). It is an overclaim in the class docblock plus a narrow duplicate window that equals the REST middleware's. | WARNING, not a gap. Confirmed in code: `IdempotentToolCall::run` releases the key for any throwable from `$work()`, and the closures in `CreateArticleTool` and `CreateTaskTool` include `->refresh()` and resource resolution after the Action committed, so a failure there frees the key although the row exists. Correct the docblock or move the post-commit steps out of the guarded closure. If the owner's rule "an idempotency key gives exactly-once creates" is read strictly, promote this to a gap. |
| WR-02 `open_retrospective` existence oracle | **Yes, D-14 and the goal clause "sensitive articles are never exposed".** | Confirmed by reading `OpenRetrospectiveTool::run`. Recorded as the one gap above. The affected party is the Admin's own AI client, no content or id leaks, so the practical impact is low, but it is a stated must-NOT with an easy fix, and the plan's own threat register rated it high. The owner may accept it as an override (record reason, accepted_by and accepted_at) instead of fixing. |
| WR-03 `update_incident_row` merges omitted fields outside the hub lock | No (no must-have asks for race-safe partial merges of rows) | WARNING. Lost update of a field is possible under two parallel updates of one row; fix by re-reading under the lock. |
| WR-04 `update_task` replaces description blind | No (owner-accepted PD-24-12; the tool description says "Replaces the whole description") | WARNING, accepted by design. |
| WR-05 `update_article` ignores `tags: null` | No (detach by empty list works) | WARNING, contract mismatch between schema (`nullable`), docblock and code. |
| IN-01 tag names used only by hidden articles still listed | No (MCP-02 requires counts of visible articles only, which holds) | INFO. The tag vocabulary is global; document it or filter. Same family as WR-02 (a name can be sensitive), owner call. |
| IN-02 to IN-05 | No | INFO (unused import, config comment, unreachable batch branch, idempotency fail-open when no token id, only reachable in tests). |

### Required Artifacts

| Artifact | Expected | Status | Details |
| -------- | -------- | ------ | ------- |
| `routes/ai.php` | one /mcp route group with credential, ability, label, limit | VERIFIED | 43 lines, matches the live route list (GET, POST, DELETE) |
| `app/Mcp/Servers/KokpitServer.php` | tools-only server, six registries | VERIFIED | 141 lines, resources/prompts/completion removed from the method map |
| `app/Mcp/Support/KokpitTool.php` | per-tool ability, Czech errors | VERIFIED | `final handle()` re-checks the ability, maps throwables via `ToolErrors` |
| `app/Mcp/Support/ArticleReader.php` | single visibility base | VERIFIED | used by all knowledge tools |
| 22 tool classes in `app/Mcp/Tools/{Knowledge,Crm}` | 4 + 3 + 4 + 2 knowledge, 6 + 3 CRM | VERIFIED | each in exactly one registry (`McpSeamTest`, `McpAccessTest`) |
| `ApiAbility` four MCP abilities | issuable on token screen | VERIFIED | enum cases present, labels from `lang/cs` |
| activity source `mcp` migration | CHECK includes `mcp` | VERIFIED | run by the orchestrator after the wave 3 merge |
| `config/kokpit.php`, `lang/cs/mcp.php` | MCP config and Czech texts | VERIFIED | |
| `composer.json` `laravel/mcp ^1.3` | AGPL-compatible dependency | VERIFIED | locked v1.3.0 (MIT); `composer check-licenses` 228 packages allowed |
| Tests: McpSeamTest, McpAccessTest, McpCanaryAuditTest, McpIdempotencyConcurrencyTest, Feature/Mcp/* | proof layer | VERIFIED | all present; passed in the orchestrator's DDEV run |

### Key Link Verification

| From | To | Via | Status | Details |
| ---- | -- | --- | ------ | ------- |
| `/mcp` routes | `KokpitServer` | `Mcp::web()` inside the guarded group | WIRED | route:list shows middleware stack |
| `KokpitServer` | 22 tools | six registry `CLASSES` constants spread into `$tools` | WIRED | walked by `McpAccessTest` |
| write tools | `SaveArticle` / incident Actions / `CreateTask` / `UpdateTask` / `AddTaskComment` | direct Action calls with `acknowledge: false` | WIRED | `McpSeamTest` enforces |
| knowledge tools | `ArticleReader::base()` | resolution and listing | WIRED | no table query in tools |
| `ThrottleMcpCalls` | `api-read` / `api-write` limiters | `KokpitServer::writeToolNames()` | WIRED | `McpWriteChannelTest` |
| `LabelMcpActivitySource` | `ActivitySource` scope | wraps `$next` | WIRED | no generator tool can detach it |
| create tools | `IdempotencyStore` | `IdempotentToolCall` | WIRED | concurrency test, 8 processes |

### Data-Flow Trace (Level 4)

| Artifact | Data Variable | Source | Produces Real Data | Status |
| -------- | ------------- | ------ | ------------------ | ------ |
| `ListTasksTool` | task page | `Task::query()` through `Project::selectable()` and `TaskResource` | Yes | FLOWING |
| `GetArticleTool` | export text | `ArticleMarkdownExport` via `ArticleReader::visible()` | Yes | FLOWING |
| `SearchKnowledgeTool` | hits | `KnowledgeSearch` on the `ArticleReader::base()` clone | Yes | FLOWING |
| `CreateArticleTool` | result | `SaveArticle::create` then `refresh()` | Yes | FLOWING |

### Behavioral Spot-Checks

| Behavior | Command | Result | Status |
| -------- | ------- | ------ | ------ |
| `/mcp` registered on three methods behind the guard stack | `ddev exec php artisan route:list --path=mcp -v` | GET, DELETE, POST, each with sanctum, any-of ability, label, throttle | PASS |
| Full suite after the final merge | cited from the orchestrator (not re-run here) | 9726 passed, 3 skipped; Audit 782 passed; PHPStan, Pint, license check, route:cache clean | PASS (cited) |

### Probe Execution

Step 7c: SKIPPED (no probe scripts declared by any plan; `find scripts -path '*/tests/probe-*.sh'` is not part of this phase).

### Requirements Coverage

Requirement IDs declared across PLAN frontmatter: 24-01 {MCP-01, MCP-02}; 24-02 {MCP-01, MCP-02, MCP-08}; 24-03 {MCP-02}; 24-04 {MCP-01, MCP-03, MCP-04, MCP-07}; 24-05 {MCP-05}; 24-06 {MCP-03, MCP-04, MCP-07}; 24-07 {MCP-06, MCP-07}; 24-08 {MCP-02, MCP-03, MCP-07}; 24-09 {MCP-03, MCP-07}; 24-10 {MCP-01, MCP-02, MCP-07, MCP-08}. Union = MCP-01 to MCP-08. REQUIREMENTS.md lists exactly MCP-01 to MCP-08 for Phase 24. No orphaned requirement.

| Requirement | Source Plans | Description | Status | Evidence |
| ----------- | ------------ | ----------- | ------ | -------- |
| MCP-01 | 24-01, 24-02, 24-04, 24-10 | endpoint auth, abilities, limiters | SATISFIED | Truth 1 |
| MCP-02 | 24-01, 24-02, 24-03, 24-08, 24-10 | knowledge reads, visible-only | SATISFIED | Truth 2 (the single `open_retrospective` differential is tracked under Truth 9) |
| MCP-03 | 24-04, 24-06, 24-08, 24-09 | article and incident writes | SATISFIED | Truth 3 |
| MCP-04 | 24-04, 24-06 | knowledge tags | SATISFIED | Truth 4 |
| MCP-05 | 24-05 | CRM reads | SATISFIED | Truth 5 |
| MCP-06 | 24-07 | task writes and comments | SATISFIED | Truth 6 |
| MCP-07 | 24-04, 24-06, 24-07, 24-08, 24-09, 24-10 | activity log and Czech errors | SATISFIED | Truth 7 |
| MCP-08 | 24-02, 24-10 | Partner matrix and canaries | SATISFIED | Truth 8 |

Bookkeeping: REQUIREMENTS.md still shows MCP-01 to MCP-08 as `[ ]` / Pending and the ROADMAP Phase 24 line is unchecked. These are updated by the orchestrator after the phase closes.

### Anti-Patterns Found

| File | Line | Pattern | Severity | Impact |
| ---- | ---- | ------- | -------- | ------ |
| `app/Mcp/Tools/Knowledge/OpenRetrospectiveTool.php` | 76-88 | differential not-found for a resolvable project | Blocker (gap above) | existence oracle, D-14 |
| `app/Mcp/Support/IdempotentToolCall.php` | 82-100 | release on any throwable incl. post-commit; docblock overclaims | Warning | duplicate create in a narrow window (WR-01) |
| `app/Mcp/Support/IncidentRows.php` | 127-166 | read-merge outside the hub lock | Warning | lost update (WR-03) |
| `app/Mcp/Tools/Crm/UpdateTaskTool.php` | 116-130 | blind description replace | Warning | accepted by PD-24-12 (WR-04) |
| `app/Mcp/Support/ArticleWriteInput.php` | 140-142, 372-376; line 15 | `tags: null` ignored; unused `Tag` import | Warning / Info | WR-05, IN-02 |

No `TBD`, `FIXME` or `XXX` debt markers were introduced in the covered `app/Mcp`, `routes/ai.php` and middleware files (checked as part of the review scan; the reviewer found none and the 24-10 acceptance greps passed).

### Human Verification Required

The plan's end-of-phase human check (24-10-PLAN.md, task with `<human-check>`) was not done and is outstanding regardless of the gap above. It must be carried into the human sign-off after the gap is closed (the overall status stays `gaps_found` now because a gap outranks it in the status order).

#### 1. Smoke test with a real MCP client against a running instance

**Test:** In the DDEV instance, issue a token with the four MCP abilities on the API token screen. Add the server to Claude Code as a remote HTTP server with the URL of `/mcp` and a static header `Authorization: Bearer <token>`. List the tools, call `get_article` on a fictional article, call `create_article` with a fictional title, and call `list_projects`.
**Expected:** All tools listed (the plan text says "Nineteen tools", but the registries, `McpAccessTest` and the roadmap all say twenty-two: the plan wording is stale, expect 22); `get_article` returns the canonical export; `create_article` returns an id and version 1 and the article appears in the panel with the source MCP in its history; `list_projects` returns the REST lookup fields.
**Why human:** Third-party client compatibility (protocol era, static headers, no OAuth discovery) cannot be asserted in Pest (research Assumption A3).

### Gaps Summary

One gap blocks a clean pass. `open_retrospective` is an existence oracle for sensitive retrospectives: it is the only MCP path where a sensitive article's presence can be inferred, because the project resolves while the retrospective answers not found. This contradicts D-14 ("existence is never revealed") and the phase goal clause "sensitive articles are never exposed". The leak is a single boolean per project to the Admin's own AI client, with no content, title or id, so the owner may prefer to accept it as an override; otherwise the fix is a small change in `OpenRetrospectiveTool` plus the test at `PageRetrospectiveToolsTest.php:339`.

Everything else in MCP-01 to MCP-08 is present, wired and covered by tests that passed in the orchestrator's DDEV run (full suite 9726 passed, Audit 782 passed, PHPStan, Pint, licenses and route caching clean). The remaining review warnings (WR-01 idempotency docblock overclaim and post-commit release, WR-03 row-merge lost update, WR-04 accepted blind description replace, WR-05 `tags: null`) do not contradict a stated must-have, but WR-01 and WR-03 are worth fixing in the same closure round. The real-client smoke test is still outstanding.

---

_Verified: 2026-12-02T13:00:00Z_
_Verifier: Claude (gsd-verifier)_
