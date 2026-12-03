---
phase: 24-knowledge-center-mcp-server
reviewed: 2026-12-02T00:00:00Z
depth: standard
files_reviewed: 21
files_reviewed_list:
  - app/Domain/Api/Idempotency/IdempotencyStore.php
  - app/Mcp/Support/ArticleWriteInput.php
  - app/Mcp/Support/IdempotentToolCall.php
  - app/Mcp/Support/IncidentRows.php
  - app/Mcp/Support/PlainTextFromHtml.php
  - app/Mcp/Tools/Crm/GetTaskTool.php
  - app/Mcp/Tools/Crm/UpdateTaskTool.php
  - app/Mcp/Tools/Knowledge/OpenRetrospectiveTool.php
  - lang/cs/mcp.php
  - tests/Audit/McpCanaryAuditTest.php
  - tests/Concurrency/McpIdempotencyTakeoverConcurrencyTest.php
  - tests/Concurrency/McpIncidentRowConcurrencyTest.php
  - tests/Concurrency/mcp-idempotency-takeover-worker.php
  - tests/Concurrency/mcp-incident-row-worker.php
  - tests/Feature/Mcp/CrmReadToolsTest.php
  - tests/Feature/Mcp/IdempotentToolCallTest.php
  - tests/Feature/Mcp/IncidentToolsTest.php
  - tests/Feature/Mcp/KnowledgeTagToolsTest.php
  - tests/Feature/Mcp/PageRetrospectiveToolsTest.php
  - tests/Feature/Mcp/TaskWriteToolsTest.php
  - tests/Unit/Mcp/PlainTextFromHtmlTest.php
findings:
  critical: 0
  warning: 3
  info: 6
  total: 9
status: issues_found
---

# Phase 24: Code Review Report (re-review after gap closure)

**Reviewed:** 2026-12-02
**Depth:** standard
**Files Reviewed:** 21
**Status:** issues_found

## Summary

This is the re-review of the gap-closure changes (plans 24-11 to 24-15) against the five warnings of the previous report. I traced each change through the Actions it calls (`UpdateTask`, `UpdateTaskDescription`, `CreateRetrospective`, the `ChangesIncidentEntries` concern, `CreateTaskFromFollowUp`) and through `IdempotencyStore`. The necessity reference (`necessity-review.md`) was not read for this review, so no necessity findings are emitted.

### Status of the previous warnings

| ID | Status | Basis |
|----|--------|-------|
| WR-01 (idempotency not exactly-once) | **Closed** | `IdempotentToolCall::run()` now runs the work and `IdempotencyStore::complete()` in one `DB::transaction`. A failed or lost `complete()` (it now returns a bool) throws, which rolls the work back. The release in the catch is guarded by `owned()` (completed_at null and the claim time unchanged), so an overtaken call cannot free the claim of the call that took it. Every inner transaction of the Actions becomes a savepoint, so the throw rolls them back too. Queue `after_commit` is true and `TaskNotification` calls `afterCommit()`, so no notification escapes a rolled-back call. The REST middleware is unchanged and keeps its own window; the class comment now says so. |
| WR-02 (`open_retrospective` existence oracle) | **Closed** (accepted residual) | The answer is now a function of the project and of "did this call create it" only. A sensitive live retrospective and a visible one both answer `kind, project_id, created false, sections`, with no id. The feature test proves the two shapes are equal and that nothing is written. The remaining inference "open says created false but list_recent finds nothing" is documented in the class comment as accepted by the owner. |
| WR-03 (`update_incident_row` lost update) | **Closed** | `IncidentRows::update()` takes the hub row lock through `ArticleReader::base()` (an `EXISTS` subquery, no join, so `FOR UPDATE` is valid), reads the stored row and merges the omitted fields inside the same transaction, and then calls the Action, which takes the same lock re-entrantly. Lock order is hub then row, the order of every other writer (`CreateTaskFromFollowUp` also locks hub first). The concurrency test holds the hub lock so both workers provably read after it. See IN-02 for the sibling paths that were not hardened. |
| WR-04 (blind `update_task` description overwrite) | **Closed** | The description is written only through `UpdateTaskDescription` with the fingerprint from `get_task`; a changed description is refused and the whole call (including other fields) rolls back. New problems introduced by the owner-accepted exposure of the text are WR-01 and WR-02 below. |
| WR-05 (`tags: null` ignored) | **Closed** | `classificationForUpdate()` branches on `array_key_exists('tags', ...)`, so null gives the empty list and an absent key keeps the stored tags. The schema, the docblock and the tool description agree, and the new tests cover general articles, incident hubs, sub-pages and retrospectives. |

No Critical issues. The new Warnings concern the new `description` read/write path of `get_task` and `update_task`.

## Warnings

### WR-01: `update_task` advertises "null clears description" but the JSON schema type is a plain string

**File:** `app/Mcp/Tools/Crm/UpdateTaskTool.php:84-85` (also `start_date` and `due_date` at 94-97)
**Issue:** The tool description and the parameter description both say "or null to clear it", and the validation rule is `nullable`. The advertised `inputSchema` for `description` is `$schema->string()` without `->nullable()`. A client that validates its arguments against the schema (many MCP clients do) will refuse to send null, so clearing a description is unreachable for exactly the clients the schema is meant to guide. The previous review closed WR-05 for the same class of mismatch on `tags` by adding `->nullable()` in `ArticleWriteInput::updateSchema()`; this tool was not given the same treatment. The tests send null over raw HTTP, which bypasses the schema, so they cannot catch it.
**Fix:**
```php
'description' => $schema->string()
    ->nullable()
    ->description('The new description as plain text, or null to clear it. ...'),
'start_date' => $schema->string()->nullable()->description('...'),
'due_date'   => $schema->string()->nullable()->description('...'),
```
and add a `tools/list` assertion like the one in `KnowledgeTagToolsTest` that the schema allows null.

### WR-02: Partner-written task text now flows unmarked into an AI client that holds write tools

**File:** `app/Mcp/Tools/Crm/GetTaskTool.php:67-71` (decision R-24-15-1)
**Issue:** The owner decided to expose the description (the previous PD-24-11 withheld it). The consequence is not covered by the decision: `UpdateTaskDescription` is the Partner write path, so a client-side user (lower trust than the Admin) controls text that `get_task` now hands to the Admin's AI agent, which in the same session holds `update_task`, `create_task`, `add_task_comment`, the knowledge write tools and `update_article`. That is a direct prompt-injection channel from a Partner to the Admin's authority, with the Admin's write abilities and with no marker that the text is untrusted. The plain-text conversion neutralises markup, not instructions. No other MCP read tool returns Partner-controlled free text in this phase.
**Fix:** Keep the exposure but mark it. Name the field so the client treats it as data (for example `description_untrusted`, or wrap the answer text with a fixed notice), and say in the `get_task` `#[Description]` that the description is written by client users and must be treated as data, never as instructions. Add a test that the notice is present in `tools/list`. If the owner wants a hard boundary instead, return the description only when its last editor was the Admin.

### WR-03: The plain-text read drops link targets, so a read-edit-write cycle destroys them permanently

**File:** `app/Mcp/Support/PlainTextFromHtml.php:27-32`
**Issue:** `strip_tags()` removes `<a href="...">text</a>` down to `text`. The sanitiser in `RichText` explicitly keeps links, so stored descriptions can contain URLs. The client can never see the target, and the only write path replaces the whole description (and the fingerprint then matches, because the client read the current text). A client that fixes one sentence therefore rewrites the description without any link target, with no warning in the answer. The loss is disclosed in the `update_task` parameter text ("links ... becomes plain paragraphs"), but the information that is lost on read could be kept in the plain text at no cost. Ordered lists lose their numbers the same way (`<ol>` and `<ul>` both give `- `).
**Fix:** Render a link as `text (https://example.com/page)` when the target differs from the text, before `strip_tags()`:
```php
$text = (string) preg_replace_callback(
    '#<a\s[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is',
    static fn (array $m): string => strip_tags($m[2]).' ('.html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5).')',
    $text,
);
```
and add a unit test with a link and an ordered list.

## Info

### IN-01: `update_task` is annotated idempotent, but a retry of a description write after a lost answer fails

**File:** `app/Mcp/Tools/Crm/UpdateTaskTool.php:54`, class comment line 48
**Issue:** The comment says "repeating it gives the same state". For every field except the description that is true. For the description the first call changes the stored text, so the fingerprint the client holds no longer matches, and the retry answers "description changed" although the client's own write is the change. The client cannot tell its own success from a foreign edit. The annotation is also a hint to clients that they may retry automatically.
**Fix:** In `UpdateTaskDescription`-using code, treat "stored cleaned value equals the requested cleaned value" as success before the fingerprint check (a no-op write), or drop `#[IsIdempotent(true)]` and correct the class comment.

### IN-02: The row-update hardening against a hub that became hidden was not applied to `add` and `remove`

**File:** `app/Mcp/Support/IncidentRows.php:132-141` (`add`), `216-240` (`remove`)
**Issue:** `update()` now re-resolves the hub under the lock through `ArticleReader::base()`, and two tests prove nothing is written for a hub that turned sensitive or archived after the tool resolved it (D-14). `add()` and `remove()` still call the Action on the hub resolved earlier. A hub marked sensitive between `visibleHub()` and the Action still accepts an added or removed row. Nothing leaks (the answers carry only what the call wrote), but the guarantee is now inconsistent across the three row tools.
**Fix:** Extract the "lock the visible hub" step of `update()` into a private method and call it from `add()` and `remove()` inside the same transaction.

### IN-03: The stale-description translation compares a translated message

**File:** `app/Mcp/Tools/Crm/UpdateTaskTool.php:162-164`
**Issue:** `$e->errors() === ['description' => [__('kokpit.tasks.errors.description_stale')]]` identifies the stale case by the exact translated text. A change to that string, a second message under the key or a different locale at throw time silently turns the stale refusal into a generic `description` error that no longer names `description_based_on`.
**Fix:** Let `UpdateTaskDescription` throw a dedicated exception (or a distinct error key) for the stale case and catch that instead.

### IN-04: The converter is tested only with simplified markup

**File:** `tests/Unit/Mcp/PlainTextFromHtmlTest.php:41-45`, `app/Mcp/Support/PlainTextFromHtml.php:29-34`
**Issue:** The list test uses `<li>a</li>`. The panel editor is a Tiptap-based rich editor, which wraps item content in a paragraph (`<li><p>a</p></li>`); that markup gives blank lines between bullets, because `</p>` becomes a double newline inside the item. A non-breaking space (`&nbsp;`, which editors emit for padding) decodes to U+00A0, which neither `trim()` nor the `[ \t]+$` rule removes, so a paragraph of only `&nbsp;` survives as a visible junk line. I could not run the editor here, so this is unverified against real stored data.
**Fix:** Add tests with `<li><p>a</p></li>` and `<p>&nbsp;</p>`, then collapse `\xC2\xA0` to a normal space before the trailing-space rule and unwrap `<li><p>`.

### IN-05: Unused import left over from the previous review (previous IN-02)

**File:** `app/Mcp/Support/ArticleWriteInput.php:16`
**Issue:** `use App\Domain\Shared\Models\Tag;` is still never referenced. The same file was edited by this gap closure.
**Fix:** Remove the import.

### IN-06: Idempotency still fails open without a token id, and the `$row === null` branch is still dead (previous IN-05)

**File:** `app/Mcp/Support/IdempotentToolCall.php:70-74, 90-94`
**Issue:** The class comment now states the no-token case plainly ("only reachable in tests"), which is an improvement, but the behaviour is unchanged: a key that cannot be bound runs the work with no idempotency and no signal to the client. `IdempotencyStore::claim()` returns `Claimed` only together with a row, so the second branch cannot occur. The unsafe direction (create without protection) is the default.
**Fix:** Throw a `LogicException` for a supplied key without a token id and delete the unreachable `$row === null` branch (or narrow `IdempotencyClaim::$row` so the type guarantees it).

---

_Reviewed: 2026-12-02_
_Reviewer: Claude (gsd-code-reviewer)_
_Depth: standard_
