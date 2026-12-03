---
phase: 24-knowledge-center-mcp-server
verified: 2026-12-02T18:00:00Z
status: human_needed
score: 9/9 must-haves verified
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
  - ".planning/phases/24-knowledge-center-mcp-server/24-11-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-11-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-12-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-12-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-13-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-13-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-14-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-14-SUMMARY.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-15-PLAN.md"
  - ".planning/phases/24-knowledge-center-mcp-server/24-15-SUMMARY.md"
  - "app/Domain/Api/Idempotency/IdempotencyStore.php"
  - "app/Domain/Audit/ActivitySourceLabel.php"
  - "app/Domain/Audit/KokpitLogActivityAction.php"
  - "app/Domain/Identity/ApiAbility.php"
  - "app/Domain/Knowledge/Actions/CreateKnowledgeTag.php"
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
  - "app/Mcp/Support/PlainTextFromHtml.php"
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
  - "tests/Concurrency/McpIdempotencyTakeoverConcurrencyTest.php"
  - "tests/Concurrency/McpIncidentRowConcurrencyTest.php"
  - "tests/Concurrency/mcp-idempotency-takeover-worker.php"
  - "tests/Concurrency/mcp-idempotency-worker.php"
  - "tests/Concurrency/mcp-incident-row-worker.php"
  - "tests/Feature/Mcp/CreateArticleToolTest.php"
  - "tests/Feature/Mcp/CrmReadToolsTest.php"
  - "tests/Feature/Mcp/GetArticleToolTest.php"
  - "tests/Feature/Mcp/IdempotentToolCallTest.php"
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
  - "tests/Unit/Mcp/PlainTextFromHtmlTest.php"
covered_digest: "v4:sha256:249c61015f1371186f26aa824f54fbd0cb13a5f87be53ccbf3671867c5f43cb3"
behavior_unverified: 0
overrides_applied: 0
re_verification:
  previous_status: gaps_found
  previous_score: 8/9
  gaps_closed:
    - "Sensitive articles are hidden everywhere through MCP as not found; their existence is never revealed (D-14): open_retrospective existence oracle (24-11, review WR-02)"
  gaps_remaining: []
  regressions: []
gaps: []
deferred: []
advisory:
  - finding: "update_task advertises 'null clears description / start_date / due_date' but the JSON schema type is a plain string (new review WR-01)"
    category: other
    reason: "A client that validates arguments against the schema cannot send null, so clearing is unreachable for it. Clearing works over raw HTTP (tests). No must-have asks for clearing through a schema-validating client. Fix: add ->nullable() to the three properties and a tools/list assertion."
    evidence_status: "code read (UpdateTaskTool.php lines 84-97); not a failing test"
  - finding: "Partner-written task text flows unmarked through get_task into an AI client that holds write tools (new review WR-02, owner decision R-24-15-1)"
    category: security
    reason: "The owner chose to expose the description; the resulting prompt-injection channel from a Partner to the Admin's agent is not marked as untrusted in the answer or the tool description. Owner call: rename the field, add a notice, or restrict to Admin-authored text."
    evidence_status: "code read (GetTaskTool.php lines 67-71); design risk, not a failing test"
  - finding: "PlainTextFromHtml drops link targets and ordered-list numbers, so a read-edit-write cycle of a description loses them (new review WR-03)"
    category: other
    reason: "Loss is disclosed in the update_task parameter text; the fingerprint then matches the client's own read, so there is no warning. Fix is cheap (render 'text (url)')."
    evidence_status: "code read (PlainTextFromHtml.php lines 27-32); not covered by a failing test"
human_verification:
  - test: "Smoke test with a real MCP client against a running instance"
    expected: "All 22 tools listed; get_article returns the canonical export; create_article returns an id and version 1 and the article appears in the panel with the source MCP in its history; list_projects returns the REST lookup fields; get_task returns description and description_fingerprint and update_task with description_based_on writes the description"
    why_human: "Third-party client compatibility (protocol era, static Authorization header, no OAuth discovery) and schema-validating client behavior cannot be asserted in Pest (research assumption A3)"
---

# Phase 24: Knowledge Center MCP Server Verification Report (re-verification)

**Phase Goal:** An Admin's MCP client can search, read, create and update knowledge articles of every kind (general, incident, sub-page, retrospective) and create and attach knowledge tags, and can read clients, projects and tasks, create and update tasks and write internal comments on them, through a remote HTTP MCP server with Sanctum token abilities (`knowledge:read`, `knowledge:write`, `crm:read`, `crm:write`), bound to the same visibility, sensitivity, secret-guard, versioning and Partner-isolation rules as the web panel; sensitive articles are never exposed, sharing is never set, no files or images are handled
**Verified:** 2026-12-02T18:00:00Z
**Status:** human_needed
**Re-verification:** Yes, after gap closure plans 24-11 to 24-15 (previous status gaps_found, 8/9)

## Re-verification Summary

The previous report found one gap (truth 9, `open_retrospective` existence oracle) and carried five review warnings (WR-01 to WR-05) that did not contradict a must-have. The gap closure plans 24-11 to 24-15 were checked against the code, not against their SUMMARY files. The ROADMAP entry defines no numbered success criteria, so the must-haves stay the eight requirements MCP-01 to MCP-08 plus the goal clause on sensitive articles (decision D-14).

| Earlier item | Plan | Result | Evidence read in code |
| ------------ | ---- | ------ | --------------------- |
| Gap: truth 9, `open_retrospective` existence oracle (review WR-02) | 24-11 | CLOSED (accepted residual) | `OpenRetrospectiveTool::run` no longer reads the sensitive flag. Only a call that created the retrospective answers with `article_id`, `version`, `redaction_no`, and that id is re-resolved through `ArticleReader::visible()`. Every other case (project already holds a live retrospective, visible or sensitive) answers the same four keys `kind, project_id, created false, sections`. Tests at `PageRetrospectiveToolsTest.php:342` (a project with a sensitive live retrospective answers exactly like one with a visible retrospective, no id) and `:366` (nothing written); the canary audit seeds a project whose retrospective is sensitive and scans the `open_retrospective` response (`McpCanaryAuditTest.php:236-291, 523`). The inference "open says created false but list_recent shows nothing" remains; the class comment documents it as accepted by the owner in chat on 2026-12-02. |
| WR-01 idempotency not exactly-once | 24-12 | CLOSED | `IdempotentToolCall::run` wraps the work and `IdempotencyStore::complete()` in one `DB::transaction`; `complete()` now returns bool and a false result throws, rolling the work back. `release()` is guarded by `owned()` (completed_at null and unchanged `locked_at`), so an overtaken call cannot free the claim of the call that took it. Class comment states what is and is not covered (REST middleware unchanged, no-token path test-only). Tests: `IdempotentToolCallTest`, `McpIdempotencyTakeoverConcurrencyTest` (real-process takeover), `McpIdempotencyConcurrencyTest` (8 processes). |
| WR-03 `update_incident_row` lost update | 24-13 | CLOSED | `IncidentRows::update()` takes the hub row lock through `ArticleReader::base()->lockForUpdate()`, reads the stored row and merges omitted fields in the same transaction, then calls the Action. A hub hidden since resolution throws `ModelNotFoundException`. Test: `McpIncidentRowConcurrencyTest` (real workers) and `IncidentToolsTest`. |
| WR-04 blind `update_task` description overwrite | 24-15 (owner decision) | CLOSED | `UpdateTaskTool` writes the description only through `UpdateTaskDescription` with `description_based_on`; missing fingerprint is a validation error; a stale fingerprint rolls back the whole call in one transaction. `GetTaskTool` returns `description` (plain text via `PlainTextFromHtml`) and `description_fingerprint`. REQUIREMENTS.md MCP-05 wording was updated to match. Tests: `TaskWriteToolsTest`, `CrmReadToolsTest`, `PlainTextFromHtmlTest`. |
| WR-05 `update_article` ignores `tags: null` | 24-14 | CLOSED | `ArticleWriteInput::classificationForUpdate` branches on `array_key_exists('tags', ...)`: present null gives the empty list (removes all tags), absent keeps stored tags; schema marks it nullable and the description, docblocks and code agree. Tests in `KnowledgeTagToolsTest`. |

All five earlier review warnings and the one verifier gap are closed. The fresh review (`24-REVIEW.md`) finds 0 critical and 3 new warnings (all in the new `description` read/write path), recorded below as advisory.

## Goal Achievement

### Observable Truths

| #   | Truth | Status | Evidence |
| --- | ----- | ------ | -------- |
| 1 | MCP-01: `/mcp` answers only the bearer token of an active Admin with at least one of the four abilities; refused token states get 401; abilities issuable; each tool listed and callable only with its own ability; per-token read and write limiters | VERIFIED | `routes/ai.php` group with `auth:sanctum`, any-of ability gate, `LabelMcpActivitySource`, `ThrottleMcpCalls` on GET, POST, DELETE; `KokpitTool` checks the ability in `shouldRegister()` and again in `handle()`. Re-run in this verification: `McpAccessTest` (401 on every refused state, 403 without MCP ability, per-ability tool lists, refused call changes nothing), `McpServerTest`, `McpWriteChannelTest` all pass. |
| 2 | MCP-02: search with filters and pages of 20, recent list, folder tree and tag counts of visible articles only, `get_article` canonical export with version and redaction number and hub rows; sensitive, archived and sub-pages of sensitive or archived hubs never returned, counted or snippeted | VERIFIED | One visibility base `ArticleReader::base()` used by every knowledge read and by the row lock of `update_incident_row`; `KnowledgeReadToolsTest`, `GetArticleToolTest`, `McpCanaryAuditTest` (exact counts, hidden needles absent from every raw response) pass. |
| 3 | MCP-03: create and update of all article kinds and incident rows through `SaveArticle` and the existing Actions; stale base, any secret-guard finding and invalid input refused in Czech naming no value; sensitive set never cleared; sharing never set or shown; creates idempotent by key | VERIFIED | `McpSeamTest` forbids a non-false acknowledge, the share-flag column name and direct writes in `app/Mcp`. Idempotency is now exactly-once by transaction (24-12) and proven with real processes. Row updates are race-safe (24-13). `CreateArticleToolTest`, `UpdateArticleToolTest`, `IncidentToolsTest`, `PageRetrospectiveToolsTest`, `ToolErrorsTest` pass. |
| 4 | MCP-04: knowledge tags created (unique ignoring case and diacritics) and attached or detached through create and update on general articles and hubs; client tags never listed, created or attached | VERIFIED | `CreateKnowledgeTag` plus `canonicalNames`; `update_article` null or empty tags removes all, absent keeps (24-14). `KnowledgeTagToolsTest` passes. Residual info item IN-01 of the first review (tag vocabulary is global, tag names used only by hidden articles are listed) is unchanged and is not a requirement break (MCP-02 counts visible articles only). |
| 5 | MCP-05: list and read clients, projects and tasks with the REST lookup fields (plus, by owner decision, `description` and `description_fingerprint` on `get_task`), filtered by name, client, project and status; archived clients and projects and their tasks not returned; malformed and unknown references give the same Czech not-found | VERIFIED | `CrmReadTools` render through the REST resources; the two extra `get_task` fields are the stated exception in REQUIREMENTS.md MCP-05. `CrmReadToolsTest` and the CRM canaries pass. |
| 6 | MCP-06: create and update tasks and add comments through `CreateTask`, `UpdateTask`, `AddTaskComment`; comments always internal; creates and comments idempotent by key; billing values and board-hidden flag never reachable | VERIFIED | `UpdateTaskTool::FIELDS` allowlist plus the guarded description; `McpSeamTest` pins `internal: true`. The description write is no longer blind (fingerprint required). `TaskWriteToolsTest` passes. |
| 7 | MCP-07: every write logged with source `mcp`, token owner as causer and the token id, metadata only; Czech errors that never contain a sensitive value or reveal a hidden article | VERIFIED | Migration extends the source CHECK; `LabelMcpActivitySource` and `KokpitLogActivityAction`; `ToolErrors` maps known exceptions to Czech text. `McpWriteChannelTest`, `ToolErrorsTest` and the canary scan of every error response pass. |
| 8 | MCP-08: endpoint and every tool declared Admin-only in the Partner matrix and proven by forged-token, missing-ability, sensitive, archived and other-client canary tests; Partner audit green | VERIFIED | `McpAccessTest` (matrix declares the endpoint and 22 tools, route walk, tool walk, Partner tokens 401) and `McpCanaryAuditTest` pass; orchestrator full suite includes the Partner audit. |
| 9 | Sensitive articles are hidden everywhere through MCP as not found and their existence is never revealed (D-14, goal clause) | VERIFIED (accepted residual) | The one differential found earlier is removed (24-11). Every read, `update_article`, the three row tools and `add_incident_page` answer one not-found for a hidden target; `update_incident_row` additionally re-checks visibility under the lock. The remaining inference through `open_retrospective` then `list_recent` is inherent to a get-or-create, is documented in the class comment and was accepted by the owner on 2026-12-02. It reveals one boolean to the Admin's own client and no content, title, id, version or redaction number. |

**Score:** 9/9 truths verified (0 present, behavior-unverified)

### Deferred Items

None. No gap was moved to a later phase.

### Advisory (New Scope, Unevidenced)

These are the three new warnings of the fresh review. None contradicts a must-have, none has a failing test, so they are reported, not blocking.

| # | Finding | Category | Why Advisory |
| - | ------- | -------- | ------------ |
| 1 | `update_task` schema types `description`, `start_date`, `due_date` as non-nullable strings while the text and the validation say "null clears" (review WR-01) | other | Clearing works over raw HTTP and in tests; a schema-validating client cannot send null. No requirement asks for clearing. |
| 2 | Partner-written task description reaches the Admin's AI agent unmarked via `get_task` (review WR-02, owner decision R-24-15-1) | security | Design consequence of an owner decision; needs an owner call (mark the field as untrusted, or restrict). |
| 3 | `PlainTextFromHtml` drops link targets and list numbers; a read-edit-write cycle loses them (review WR-03) | other | Disclosed in the tool text; cheap fix; no must-have. |

The six info items of the review (IN-01 to IN-06: `update_task` marked idempotent although a retry of a description write fails, `add`/`remove` row paths not given the lock-time visibility re-check, stale-description detection by translated text, simplified converter test markup, unused `Tag` import in `ArticleWriteInput.php`, idempotency fail-open without a token id) are informational and do not change the verdict.

### Required Artifacts

| Artifact | Expected | Status | Details |
| -------- | -------- | ------ | ------- |
| `routes/ai.php` | one /mcp route group with credential, ability, label, limit | VERIFIED | unchanged since the first verification |
| `app/Mcp/Servers/KokpitServer.php`, `app/Mcp/Support/KokpitTool.php`, `ArticleReader.php` | server, tool base, single visibility base | VERIFIED | wired; used by all tools |
| 22 tool classes in `app/Mcp/Tools/{Knowledge,Crm}` | 4 + 3 + 4 + 2 knowledge, 6 + 3 CRM | VERIFIED | `McpAccessTest` asserts exactly 22, each in one registry |
| `app/Mcp/Tools/Knowledge/OpenRetrospectiveTool.php` | same answer for hidden and visible retrospectives | VERIFIED | read in full; two answer shapes only |
| `app/Mcp/Support/IdempotentToolCall.php`, `app/Domain/Api/Idempotency/IdempotencyStore.php` | work and stored result commit together; owned release | VERIFIED | read in full |
| `app/Mcp/Support/IncidentRows.php` | locked read-merge for row updates | VERIFIED | `update()` lines 160-215 |
| `app/Mcp/Support/ArticleWriteInput.php` | tags null contract | VERIFIED | lines 348-376 |
| `app/Mcp/Tools/Crm/UpdateTaskTool.php`, `GetTaskTool.php`, `app/Mcp/Support/PlainTextFromHtml.php` | guarded description write and plain-text read | VERIFIED | substantive and wired; see advisory 1 and 3 |
| `database/migrations/2026_12_02_000100_add_mcp_to_activity_log_source_check.php` | CHECK includes `mcp` | VERIFIED | unchanged |
| `composer.json` `laravel/mcp` | AGPL-compatible dependency | VERIFIED | unchanged; license check cited green by the orchestrator |
| Proof layer: `McpSeamTest`, `McpAccessTest`, `McpCanaryAuditTest`, three Concurrency tests, `tests/Feature/Mcp/*`, `PlainTextFromHtmlTest` | tests | VERIFIED | all present; see spot-checks |

### Key Link Verification

| From | To | Via | Status | Details |
| ---- | -- | --- | ------ | ------- |
| `/mcp` routes | `KokpitServer` | `Mcp::web()` in the guarded group | WIRED | unchanged |
| write tools | panel Actions | direct Action calls, `acknowledge: false` | WIRED | `McpSeamTest` |
| create tools | `IdempotencyStore` | `IdempotentToolCall::run` with transaction around work and `complete()` | WIRED | `IdempotentToolCallTest`, takeover concurrency test |
| `update_incident_row` | hub row lock | `ArticleReader::base()->lockForUpdate()` then row Action | WIRED | `McpIncidentRowConcurrencyTest` |
| `update_task` | `UpdateTaskDescription` | `description_based_on` fingerprint from `get_task` | WIRED | `TaskWriteToolsTest` |
| `open_retrospective` | `CreateRetrospective`, `ArticleReader::visible` | only a created result is resolved for an id | WIRED | `PageRetrospectiveToolsTest`, canary audit |

### Data-Flow Trace (Level 4)

| Artifact | Data Variable | Source | Produces Real Data | Status |
| -------- | ------------- | ------ | ------------------ | ------ |
| `GetTaskTool` | description, fingerprint | `$task->description` through `PlainTextFromHtml` and `UpdateTaskDescription::fingerprint` | Yes | FLOWING |
| `UpdateTaskTool` | description write | `PlainTextToHtml` into `UpdateTaskDescription` | Yes | FLOWING |
| `OpenRetrospectiveTool` | result | `CreateRetrospective` result, id resolved via visibility base | Yes | FLOWING |
| `IncidentRows::update` | merged row | stored row read under the lock | Yes | FLOWING |

### Behavioral Spot-Checks

Run through DDEV, one process at a time, never `--parallel`, on the current branch.

| Behavior | Command | Result | Status |
| -------- | ------- | ------ | ------ |
| Retrospective same-answer, canary audit, idempotent call, tags, task writes, incident tools, converter unit tests, seam arch test, access audit | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Mcp/PageRetrospectiveToolsTest.php tests/Audit/McpCanaryAuditTest.php tests/Feature/Mcp/IdempotentToolCallTest.php tests/Feature/Mcp/KnowledgeTagToolsTest.php tests/Feature/Mcp/TaskWriteToolsTest.php tests/Feature/Mcp/IncidentToolsTest.php tests/Unit/Mcp tests/Arch/McpSeamTest.php tests/Audit/McpAccessTest.php` | 168 passed (59479 assertions) | PASS |
| Real-process concurrency (takeover, incident row, 8-process idempotency) plus CRM reads and update_article | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Concurrency/McpIdempotencyTakeoverConcurrencyTest.php tests/Concurrency/McpIncidentRowConcurrencyTest.php tests/Concurrency/McpIdempotencyConcurrencyTest.php tests/Feature/Mcp/CrmReadToolsTest.php tests/Feature/Mcp/UpdateArticleToolTest.php` | 50 passed (554 assertions) | PASS |
| Full suite after the final merge | cited from the orchestrator (not re-run here) | 9762 passed, 3 skipped, 0 failed; PHPStan and Pint clean | PASS (cited) |

### Probe Execution

Step 7c: SKIPPED (no plan declares a probe script).

### Requirements Coverage

Requirement IDs declared across PLAN frontmatter: 24-01 {MCP-01, MCP-02}; 24-02 {MCP-01, MCP-02, MCP-08}; 24-03 {MCP-02}; 24-04 {MCP-01, MCP-03, MCP-04, MCP-07}; 24-05 {MCP-05}; 24-06 {MCP-03, MCP-04, MCP-07}; 24-07 {MCP-06, MCP-07}; 24-08 {MCP-02, MCP-03, MCP-07}; 24-09 {MCP-03, MCP-07}; 24-10 {MCP-01, MCP-02, MCP-07, MCP-08}; 24-11 {MCP-02, MCP-03}; 24-12 {MCP-03, MCP-06}; 24-13 {MCP-03}; 24-14 {MCP-04}; 24-15 {MCP-05, MCP-06}. Union = MCP-01 to MCP-08. REQUIREMENTS.md maps exactly MCP-01 to MCP-08 to Phase 24. No orphaned and no unclaimed requirement.

| Requirement | Source Plans | Status | Evidence |
| ----------- | ------------ | ------ | -------- |
| MCP-01 | 24-01, 24-02, 24-04, 24-10 | SATISFIED | Truth 1 |
| MCP-02 | 24-01, 24-02, 24-03, 24-08, 24-10, 24-11 | SATISFIED | Truth 2, 9 |
| MCP-03 | 24-04, 24-06, 24-08, 24-09, 24-11, 24-12, 24-13 | SATISFIED | Truth 3 |
| MCP-04 | 24-04, 24-06, 24-14 | SATISFIED | Truth 4 |
| MCP-05 | 24-05, 24-15 | SATISFIED | Truth 5 |
| MCP-06 | 24-07, 24-12, 24-15 | SATISFIED | Truth 6 |
| MCP-07 | 24-04, 24-06, 24-07, 24-08, 24-09, 24-10 | SATISFIED | Truth 7 |
| MCP-08 | 24-02, 24-10 | SATISFIED | Truth 8 |

Bookkeeping for the orchestrator: REQUIREMENTS.md still shows MCP-01 to MCP-08 as `[ ]` / Pending, and the ROADMAP Phase 24 entry still reads "10/15 plans executed" with plans 24-11 to 24-15 unchecked. Both must be updated when the phase closes.

### Anti-Patterns Found

| File | Line | Pattern | Severity | Impact |
| ---- | ---- | ------- | -------- | ------ |
| `app/Mcp/Tools/Crm/UpdateTaskTool.php` | 84-97 | nullable semantics advertised, schema not nullable | Warning (advisory 1) | clearing unreachable for schema-validating clients |
| `app/Mcp/Tools/Crm/GetTaskTool.php` | 67-71 | Partner-controlled text returned unmarked | Warning (advisory 2) | prompt-injection channel, owner call |
| `app/Mcp/Support/PlainTextFromHtml.php` | 27-32 | link targets and list numbers dropped | Warning (advisory 3) | lossy read-edit-write |
| `app/Mcp/Support/ArticleWriteInput.php` | 16 | unused `Tag` import | Info | none |
| `app/Mcp/Support/IdempotentToolCall.php` | 70-74, 90-94 | fail-open without token id, dead `$row === null` branch | Info | only reachable in tests |

No `TBD`, `FIXME` or `XXX` markers in `app/Mcp`, `routes/ai.php` or `app/Domain/Api/Idempotency` (grep returned nothing).

### Human Verification Required

#### 1. Smoke test with a real MCP client against a running instance

**Test:** In the DDEV instance, issue a token with the four MCP abilities on the API token screen. Add the server to Claude Code as a remote HTTP server with the URL of `/mcp` and a static header `Authorization: Bearer <token>`. List the tools, call `get_article` on a fictional article, call `create_article` with a fictional title, call `list_projects`, then call `get_task` and `update_task` with a description and the returned `description_fingerprint`.
**Expected:** All 22 tools are listed (the 24-10 plan text says "Nineteen tools"; that wording is stale, the registries, `McpAccessTest` and the roadmap say twenty-two). `get_article` returns the canonical export. `create_article` returns an id and version 1 and the article appears in the panel with the source MCP in its history. `list_projects` returns the REST lookup fields. `update_task` writes the description and is refused with a Czech message when the fingerprint is stale. Note whether the client lets you send `null` for a description (advisory 1).
**Why human:** Third-party client compatibility (protocol era, static headers, no OAuth discovery) and the behavior of a schema-validating client cannot be asserted in Pest (research assumption A3). This end-of-phase check of plan 24-10 has never been done.

### Gaps Summary

No gaps. The single verifier gap of the first report (`open_retrospective` existence oracle) and the five review warnings are closed in code and covered by tests that pass in this run, including real-process concurrency proofs for idempotent takeover and row updates. The status is `human_needed` only because the real-client smoke test of plan 24-10 is outstanding. The three new review warnings are advisory and need owner decisions (clearing semantics in the schema, marking Partner-written text as untrusted, lossless link rendering); none contradicts MCP-01 to MCP-08 as written.

---

_Verified: 2026-12-02T18:00:00Z_
_Verifier: Claude (gsd-verifier)_
