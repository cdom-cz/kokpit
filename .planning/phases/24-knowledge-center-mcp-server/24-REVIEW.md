---
phase: 24-knowledge-center-mcp-server
reviewed: 2026-12-02T00:00:00Z
depth: standard
files_reviewed: 54
files_reviewed_list:
  - app/Domain/Audit/ActivitySourceLabel.php
  - app/Domain/Audit/KokpitLogActivityAction.php
  - app/Domain/Identity/ApiAbility.php
  - app/Domain/Knowledge/Actions/CreateKnowledgeTag.php
  - app/Domain/Knowledge/Queries/FolderTree.php
  - app/Domain/Knowledge/Queries/KnowledgeTagCounts.php
  - app/Http/Middleware/LabelMcpActivitySource.php
  - app/Http/Middleware/ThrottleMcpCalls.php
  - app/Mcp/Servers/KokpitServer.php
  - app/Mcp/Support/ArticleReader.php
  - app/Mcp/Support/ArticleWriteInput.php
  - app/Mcp/Support/IdempotentToolCall.php
  - app/Mcp/Support/IncidentRows.php
  - app/Mcp/Support/KnowledgeHits.php
  - app/Mcp/Support/KokpitTool.php
  - app/Mcp/Support/LookupPage.php
  - app/Mcp/Support/PlainTextToHtml.php
  - app/Mcp/Support/ToolErrors.php
  - app/Mcp/Tools/Crm/AddTaskCommentTool.php
  - app/Mcp/Tools/Crm/CreateTaskTool.php
  - app/Mcp/Tools/Crm/CrmReadTools.php
  - app/Mcp/Tools/Crm/CrmWriteTools.php
  - app/Mcp/Tools/Crm/GetClientTool.php
  - app/Mcp/Tools/Crm/GetProjectTool.php
  - app/Mcp/Tools/Crm/GetTaskTool.php
  - app/Mcp/Tools/Crm/ListClientsTool.php
  - app/Mcp/Tools/Crm/ListProjectsTool.php
  - app/Mcp/Tools/Crm/ListTasksTool.php
  - app/Mcp/Tools/Crm/UpdateTaskTool.php
  - app/Mcp/Tools/Knowledge/AddIncidentPageTool.php
  - app/Mcp/Tools/Knowledge/AddIncidentRowTool.php
  - app/Mcp/Tools/Knowledge/CreateArticleTool.php
  - app/Mcp/Tools/Knowledge/CreateIncidentTool.php
  - app/Mcp/Tools/Knowledge/CreateTagTool.php
  - app/Mcp/Tools/Knowledge/GetArticleTool.php
  - app/Mcp/Tools/Knowledge/IncidentWriteTools.php
  - app/Mcp/Tools/Knowledge/KnowledgeReadTools.php
  - app/Mcp/Tools/Knowledge/KnowledgeWriteTools.php
  - app/Mcp/Tools/Knowledge/ListFoldersAndTagsTool.php
  - app/Mcp/Tools/Knowledge/ListRecentTool.php
  - app/Mcp/Tools/Knowledge/OpenRetrospectiveTool.php
  - app/Mcp/Tools/Knowledge/PageRetrospectiveWriteTools.php
  - app/Mcp/Tools/Knowledge/RemoveIncidentRowTool.php
  - app/Mcp/Tools/Knowledge/SearchKnowledgeTool.php
  - app/Mcp/Tools/Knowledge/UpdateArticleTool.php
  - app/Mcp/Tools/Knowledge/UpdateIncidentRowTool.php
  - bootstrap/app.php
  - composer.json
  - config/kokpit.php
  - database/migrations/2026_12_02_000100_add_mcp_to_activity_log_source_check.php
  - lang/cs/enums.php
  - lang/cs/kokpit.php
  - lang/cs/mcp.php
  - routes/ai.php
findings:
  critical: 0
  warning: 5
  info: 5
  total: 10
  necessity: 2
status: issues_found
---

# Phase 24: Code Review Report

**Reviewed:** 2026-12-02
**Depth:** standard
**Files Reviewed:** 54
**Status:** issues_found

## Summary

The MCP layer is, on the whole, carefully built and the high-risk invariants hold up when traced through the source and the laravel/mcp 1.3.0 vendor code:

- Authentication: the route group is `auth:sanctum` plus an any-of `ability:` gate, with `sanctum.stateful = []`, so only a bearer token of an active Admin reaches `/mcp`. Each tool re-checks its own ability in `shouldRegister()` and in `handle()`. All 22 tool classes appear in exactly one registry, and their `isWrite()`/`requiredAbility()` values are consistent with their annotations.
- Hidden data: every knowledge read and write resolves through `ArticleReader::base()`. Search, recent, folder counts and tag counts all clone that base, and I found no top-level `orWhere` in `KnowledgeSearch` that could escape the `sensitive = false` predicate. Sensitive, archived and sub-pages of hidden hubs all answer the one not-found text.
- Secret guard: `acknowledge: false` is a constant in every write path. `ToolErrors` names the rule and the line only, never the value, and no exception message reaches the client (unknown throwables are `report()`ed and answered with a generic text).
- CRM reads: results go through the REST resources (id/name/key/status/priority only), so no rate, price or contact field can leak. Task writes go through `CreateTask`/`UpdateTask`/`AddTaskComment` with comments hard-wired to `internal: true, escalation: false`.
- Streaming cannot detach the activity-source label: no tool returns a generator, so the `LabelMcpActivitySource` scope is still active when the tool runs.

No Critical issues were found. The Warnings below are correctness and robustness defects around idempotency guarantees, an existence oracle, lost-update windows and a contract mismatch. The Info items are minor.

Necessity assessment: `$HOME/.claude/gsd-core/references/necessity-review.md` was not read for this review, so the two necessity findings below rest on repository evidence only and are labelled as such.

## Warnings

### WR-01: Idempotency does not give exactly-once creates in the stale-lock and post-commit-failure windows

**File:** `app/Mcp/Support/IdempotentToolCall.php:82-100` (with `app/Domain/Api/Idempotency/IdempotencyStore.php` `takeOver()`)
**Issue:** The class comment promises that "a failure after the work succeeded, while the result is being stored, does not release the key: the work was done, and a retry must not do it twice". That is not what happens. `complete()` failing (or the process dying) after `$work()` committed leaves the claim row uncompleted. `IdempotencyStore::takeOver()` hands an uncompleted claim to the next caller once `locked_at` is older than `kokpit.api.idempotency_stale_lock_seconds` (120 s), so the retry runs `$work()` again and creates a duplicate article, incident, task or comment. The same applies to a request that is merely slower than 120 s.

The `catch (Throwable)` around `$work()` also calls `release()` for any throwable, including one thrown after the Action already committed. In `CreateTaskTool` the closure also contains `->refresh()` and `TaskResource::...->resolve()`, and in `CreateArticleTool` it contains `->refresh()`. A failure there releases the key although the row exists, and the retry then duplicates it.

The REST middleware has the same crash window, but the project's stated rule for this phase is "an idempotency key must give exactly-once creates", and the comment here claims a stronger guarantee than the code delivers.

**Fix:** Either correct the comment and document the 120 s window, or close it. The most direct approach is to make the claim completion part of the same database transaction as the create:
```php
return DB::transaction(function () use (...) {
    $result = $work();
    $this->store->complete($row, 200, json_encode($result, ...));
    return $result;
});
```
with the claim insert (which must stay outside the transaction) released only on a rollback. At minimum, move everything that can throw after the commit (`refresh()`, `TaskResource` resolve) out of the guarded `$work` closure, or have the release path check whether the entity was already created before freeing the key.

### WR-02: `open_retrospective` is an existence oracle for sensitive retrospectives (violates D-14)

**File:** `app/Mcp/Tools/Knowledge/OpenRetrospectiveTool.php:76-88`
**Issue:** The docblock says a sensitive live retrospective "answers the same text, so its existence and id are never revealed". The text is the same as for an unknown project, but the project itself resolves (the same token can read it with `get_project`). For every project without a hidden retrospective the tool succeeds. For a project that has a live sensitive retrospective, it alone returns not found. A client can therefore walk the project list and learn exactly which projects have a sensitive retrospective, which is the existence leak D-14 forbids. `CreateRetrospective::handle` has also already run by then (a no-op for an existing row, but still executed).

**Fix:** Do not answer not-found for a resolvable project. Either refuse before calling the Action with an answer that is identical for "project unknown" and "project has a sensitive retrospective" by treating a sensitive live retrospective as "cannot be opened here" for every project in the same indistinguishable way, or look up the live retrospective through `ArticleReader::base()` first and return the "created: false" shape without an id when it is hidden. The simplest consistent option is a distinct neutral answer, for example "this project's retrospective cannot be opened over MCP", returned for the sensitive case and clearly documented as revealing nothing beyond what the Admin already controls.

### WR-03: `update_incident_row` merges omitted fields outside the hub lock (lost update)

**File:** `app/Mcp/Support/IncidentRows.php:127-166` (`update()` reads `$stored` at line 129; the Actions lock the hub only afterwards)
**Issue:** The tool advertises "send only the fields to change, the others keep their stored values". The merge `$given['text'] ?? $stored->text` uses a row read before the Action takes the hub lock. Two parallel updates of different fields of the same row (for example one changes `state`, the other `text`) can read the same stored row. Whichever commits second writes the stale value of the other field back, silently losing the first change. `update_article` is protected by `base_version` and `update_task` merges under `lockForUpdate` inside `UpdateTask`, so this is the one write path where the "omitted keeps stored" promise is not race-safe.

**Fix:** Do the read-merge inside the lock. Either wrap the call in a transaction that locks the hub and re-reads the row (`DB::transaction(fn () => ... $this->stored(...)->lockForUpdate() ...)` before calling the Action), or pass the omitted fields to the Action as "not given" and let it merge under its own lock.

### WR-04: `update_task` replaces the whole description blind and without any conflict guard

**File:** `app/Mcp/Tools/Crm/UpdateTaskTool.php:116-130` (design decision PD-24-12 in `24-01-PLAN.md`)
**Issue:** `description` is a full replacement, yet the client can never have read the current value, because `get_task` returns no description (PD-24-11). Every description write is therefore a blind overwrite. The Partner side edits task descriptions through `UpdateTaskDescription`, which protects against exactly this with a stored-text fingerprint ("never a silent overwrite"). `UpdateTask` has no such guard, so an MCP write can destroy text a Partner (or the Admin in the panel) just wrote, with no error and no history. The decision was recorded as owner-accepted, so this is a data-loss risk by design rather than an oversight, but it is the only MCP write that can overwrite human text without any staleness check.

**Fix:** Offer an append-only form instead of replacement (for example `description_append`, or turn description changes into a comment), or require an expected fingerprint and expose it from `get_task`. If the current behaviour stays, say plainly in the tool `Description` that the description is replaced without being readable first, so the AI client does not use it casually.

### WR-05: `update_article` ignores `tags: null` although the schema marks it nullable and the code comment says null clears

**File:** `app/Mcp/Support/ArticleWriteInput.php:140-142, 372-376`
**Issue:** `updateSchema()` declares `tags` as `nullable()`, and the docblock above it says "for the three links and the tags, null or an empty list clears". In `classificationForUpdate()`, `$given = $validated['tags'] ?? null; is_array($given) ? ... : <stored tags>` treats an explicit `null` as "keep the stored tags". The three links do clear on null (via `array_key_exists`), so the two behave differently. A client that sends `tags: null` expecting removal gets a success answer and silently unchanged tags.

**Fix:** Decide the contract and make code, schema and comment agree. To honour the comment, branch on `array_key_exists('tags', $validated)`: `null` or `[]` gives an empty tag list. Otherwise remove `->nullable()` from the `tags` schema and correct the docblock.

## Info

### IN-01: Tags used only by hidden articles are still listed by name

**File:** `app/Domain/Knowledge/Queries/KnowledgeTagCounts.php:48-60`
**Issue:** The count is correctly limited to visible articles, but every knowledge tag is listed ("a tag without a counted article is listed with a count of 0"). A tag attached only to sensitive or archived articles therefore still shows its name, which can itself be sensitive (a tag such as a client's breach name). `create_tag` likewise reveals through `created: false` that such a name exists. The count reveals nothing, but the name does.
**Fix:** If tag names can be sensitive in practice, list only tags with a visible count above 0 plus tags that have no article at all (an unused tag). Otherwise document that the tag vocabulary is global.

### IN-02: Unused import

**File:** `app/Mcp/Support/ArticleWriteInput.php:15`
**Issue:** `use App\Domain\Shared\Models\Tag;` is never referenced.
**Fix:** Remove the import.

### IN-03: `kokpit.mcp.page_size` is documented as governing all list tools but only governs the CRM ones

**File:** `config/kokpit.php:187-188` (comment), `app/Mcp/Support/LookupPage.php:35`
**Issue:** The config comment says `page_size` is the "items of one page of a listing or search tool". Only `LookupPage` reads it. `search_knowledge` and `list_recent` use `KnowledgeSearch::PER_PAGE` (a constant of 20), so changing the setting would give the two groups of tools different page sizes while the tool descriptions say "20 per page" in both.
**Fix:** Correct the config comment to name the CRM lookups only, or let both read the same constant.

### IN-04: Batch handling in `ThrottleMcpCalls` cannot be reached (necessity)

**File:** `app/Http/Middleware/ThrottleMcpCalls.php:54-66`
**Category:** necessity
**Issue:** `limiterFor()` treats a JSON list as a batch and counts it as a write when any element is a write call. `Laravel\Mcp\Server::handle()` (vendor `Server.php:226`) rejects any non-empty JSON list with "Invalid Request: The request must be a JSON object", so a batch never reaches a tool, and the write limiter never needs to account for one. The evidence is the vendor check at that line plus the fact that `KokpitServer` registers no `ToolSearch` (the only other multi-call path, `ExecuteTools`). This rests on the pinned package behaviour (laravel/mcp 1.3.0), so it is a judgment about future versions. Also note that a write call sent as a notification (no `id`) is dropped by the server and never runs, yet still consumes the write bucket.
**Fix:** Drop the `array_is_list` branch and the batch wording, or keep it with a comment that it is defence against a future package version.

### IN-05: Idempotency silently falls open when the actor has no personal access token (necessity)

**File:** `app/Mcp/Support/IdempotentToolCall.php:61-65, 80-82`
**Category:** necessity
**Issue:** When `tokenId()` is null (`currentAccessToken()` is not a `PersonalAccessToken`) or the claim returns no row, the code runs `$work()` without any idempotency while the client believes the key was honoured. In production neither state can occur: `config/sanctum.php` has `stateful = []`, so the only credential is a personal access token, and `IdempotencyStore::claim()` returns `Claimed` only together with a row. The state is reachable only in tests that use `Sanctum::actingAs`, where it hides a missing token instead of failing. The fail-open choice (run the work) is the unsafe direction for a create.
**Fix:** Fail closed: throw (or answer an error) when a key is supplied and no token id can be resolved, and remove the unreachable `$row === null` branch, or document why it must stay.

---

_Reviewed: 2026-12-02_
_Reviewer: Claude (gsd-code-reviewer)_
_Depth: standard_
