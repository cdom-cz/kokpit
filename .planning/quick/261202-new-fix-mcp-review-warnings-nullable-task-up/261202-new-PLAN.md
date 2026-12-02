---
phase: 261202-new-fix-mcp-review-warnings-nullable-task-up
plan: 261202-new
type: execute
wave: 1
depends_on: []
files_modified:
  - app/Mcp/Tools/Crm/UpdateTaskTool.php
  - tests/Feature/Mcp/TaskWriteToolsTest.php
  - app/Mcp/Support/PlainTextFromHtml.php
  - tests/Unit/Mcp/PlainTextFromHtmlTest.php
autonomous: true
requirements: [MCP-05, MCP-06]

estimate:
  tokens: 35000
  raw_tokens: 35000
  tasks: 2
  confidence: low

must_haves:
  truths:
    - "tools/list advertises the update_task parameters description, start_date and due_date with type [\"string\", \"null\"], so a client that validates against the schema can send null to clear them (WR-01); title and every other parameter keep their current schema"
    - "get_task shows a stored link as 'label (url)' with the stored href decoded exactly once; only the label when the label already equals the url or equals it without 'mailto:'; only the url when the label is empty; only the label when the link has no href (WR-03)"
    - "get_task numbers ordered-list items '1. ', '2. ', ... starting at the <ol start> value; bullet items keep '- '; a nested list is indented two spaces per level and keeps its own numbering (WR-03)"
    - "Escaped markup, in the text or inside a link target, stays visible text and never becomes or swallows a tag: tags are stripped first, entities decoded after"
    - "Sending a read description back through update_task (PlainTextToHtml, then RichText::clean) and reading it again gives the same text; PlainTextToHtml is unchanged"
    - "The update_task description parameter text tells the client that a link reads as label (url) and list items as '- ' or '1. ' lines, and that what it sends is stored as plain paragraphs; it is printable ASCII English"
  artifacts:
    - path: "app/Mcp/Tools/Crm/UpdateTaskTool.php"
      provides: "update_task schema with nullable description, start_date, due_date and the new description parameter text"
      contains: "->nullable()"
    - path: "app/Mcp/Support/PlainTextFromHtml.php"
      provides: "HTML to plain text read that keeps link targets as label (url) and numbers ordered lists through a stack of open lists"
      contains: "preg_replace_callback"
    - path: "tests/Unit/Mcp/PlainTextFromHtmlTest.php"
      provides: "Unit coverage of links, ordered and nested lists, escaped link markup and round-trip stability"
      contains: "RichText::clean"
    - path: "tests/Feature/Mcp/TaskWriteToolsTest.php"
      provides: "tools/list assertions for the nullable update_task parameters and the description parameter text"
      contains: "inputSchema"
  key_links:
    - from: "app/Mcp/Tools/Crm/GetTaskTool.php"
      to: "app/Mcp/Support/PlainTextFromHtml.php"
      via: "run() returns 'description' => PlainTextFromHtml::convert($task->description) (only caller, unchanged)"
      pattern: "PlainTextFromHtml::convert"
    - from: "app/Mcp/Tools/Crm/UpdateTaskTool.php"
      to: "app/Mcp/Support/PlainTextToHtml.php"
      via: "run() writes the description through PlainTextToHtml::convert($text) and UpdateTaskDescription (unchanged)"
      pattern: "PlainTextToHtml::convert"
    - from: "tests/Feature/Mcp/TaskWriteToolsTest.php"
      to: "app/Mcp/Tools/Crm/UpdateTaskTool.php"
      via: "McpHttp::list($token) -> result.tools[name=update_task].inputSchema.properties"
      pattern: "inputSchema"
---

<objective>
Close the two MCP code-review warnings WR-01 and WR-03 of `.planning/phases/24-knowledge-center-mcp-server/24-REVIEW.md`.

- WR-01: `update_task` promises "null clears" for description, start_date and due_date, but its JSON schema types them as plain strings, so a schema-validating MCP client can never send null. Mark the three as nullable and prove it through `tools/list`.
- WR-03: the plain-text read of a task description (`get_task`) drops link targets and the numbers of ordered lists, so a read-edit-write cycle destroys them. Keep the target as `label (url)` and number ordered items, without changing the security order or the write converter.

Purpose: a client that reads and rewrites a description must not silently lose information that the read could keep at no cost, and must be able to clear fields the tool says it can clear.
Output: nullable schema plus a tools/list test, a link- and list-aware `PlainTextFromHtml`, an updated `update_task` description parameter text, and unit tests including round-trip stability.

Out of scope (do not touch): WR-02 (Partner-written text reaching the AI client, waits for an owner decision), every Info item IN-01 to IN-06 of the same review (notably IN-04: `<li><p>` markup and `&nbsp;` lines keep their current behaviour), nullability of any other tool, `PlainTextToHtml`, `GetTaskTool`.
</objective>

<execution_context>
@~/.claude/gsd-core/workflows/execute-plan.md
@~/.claude/gsd-core/templates/summary.md
</execution_context>

<context>
@.planning/STATE.md
@.claude/CLAUDE.md
@.planning/phases/24-knowledge-center-mcp-server/24-REVIEW.md
@app/Mcp/Tools/Crm/UpdateTaskTool.php
@app/Mcp/Support/PlainTextFromHtml.php
@app/Mcp/Support/PlainTextToHtml.php
@app/Domain/Shared/Text/RichText.php
@tests/Unit/Mcp/PlainTextFromHtmlTest.php
@tests/Feature/Mcp/KnowledgeTagToolsTest.php

<interfaces>
Facts extracted from the codebase and the main checkout's vendor during planning:

- Schema serialisation: `$schema->string()->nullable()` serialises to `'type' => ['string', 'null']` (Illuminate\JsonSchema\Serializer::serialize, the nullable branch appends 'null' to the type); object properties are serialised one by one, and laravel/mcp v1.3.0 `Tool::toArray()` puts the result under `inputSchema`. Precedent: `app/Mcp/Support/ArticleWriteInput.php` updateSchema() uses `->nullable()` on folder_id, client_id, project_id and tags.
- `UpdateTaskTool::schema()` (app/Mcp/Tools/Crm/UpdateTaskTool.php lines 75-106): `description` (line 84), `start_date` (line 94) and `due_date` (line 96) are `$schema->string()->description(...)` today. The validation rules in run() already say `nullable` for all three; run() needs no change.
- tools/list test pattern (tests/Feature/Mcp/KnowledgeTagToolsTest.php lines 316-324): `$tools = McpHttp::message(McpHttp::list($token))['result']['tools'] ?? [];` then `array_values(array_filter(..., static fn (mixed $tool): bool => is_array($tool) && ($tool['name'] ?? null) === 'update_article'))`, `expect($update)->toHaveCount(1)` and read `$update[0]['inputSchema']['properties'][...]`. In TaskWriteToolsTest the token helper is `taskWriteToolsToken()` (crm:write by default); helpers in that file carry the prefix `taskWriteTools` because Pest loads all test files into one namespace.
- Every tool and parameter description must match `/^[\x20-\x7E]+$/` (tests/Audit/McpAccessTest.php "describes every tool and every parameter in English printable ASCII", tests/Feature/Mcp/McpServerTest.php).
- `PlainTextFromHtml::convert(?string $html): string` today: normalise line endings; `<br>` to newline; `<li ...>` to newline plus `- `; the closing tags of p, div, h1-h6, blockquote, pre, ul, ol, table, tr to a blank line; then the single line `$text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');`; then trailing spaces and tabs per line removed, three or more newlines collapsed to two, trim. Only caller: app/Mcp/Tools/Crm/GetTaskTool.php line 69.
- `PlainTextToHtml::convert(string $text): string`: trims, splits paragraphs on `\n[ \t]*\n\s*`, trims each paragraph, escapes it with htmlspecialchars, joins lines with `<br>`, wraps each paragraph in `<p>`. It creates no link and no list.
- Stored shapes from `RichText::clean()` (checked against the real Symfony sanitiser during planning; RichText has no application dependency, so a Pest Unit test can call it):
  - editor `<p>See <a href="https://example.com/docs?a=1&b=2">the docs</a> now</p>` is stored as `<p>See <a href="https://example.com/docs?a&#61;1&amp;b&#61;2" rel="noopener noreferrer nofollow" target="_blank">the docs</a> now</p>` (the sanitiser encodes `=` as `&#61;`, `@` as `&#64;`, `&` as `&amp;` in attributes and text; attributes are always double-quoted, href first)
  - `<a href="mailto:jane@example.com">jane@example.com</a>` is stored as `<a href="mailto:jane&#64;example.com" rel="noopener noreferrer nofollow" target="_blank">jane&#64;example.com</a>`
  - `<ol start="3">` keeps its start attribute
  - a javascript: or relative link keeps the element but loses href: `<a rel="noopener noreferrer nofollow" target="_blank">x</a>`
  - a `<` inside an href is stored as `&lt;`, for example `href="https://example.com/?q&#61;&lt;b&gt;"`
- Host tooling in this worktree: no vendor/ directory, no database. Host PHP CLI is available for `php -l` and for a plain PHP script that requires the two converter files directly (both have no dependencies). Pest, PHPStan and Pint run only after the merge, in DDEV.
</interfaces>
</context>

<tasks>

<task type="tracer">
  <name>Task 1: update_task advertises null for description, start_date and due_date in tools/list (WR-01)</name>
  <files>app/Mcp/Tools/Crm/UpdateTaskTool.php, tests/Feature/Mcp/TaskWriteToolsTest.php</files>
  <action>
In `UpdateTaskTool::schema()` add `->nullable()` to the three entries `description`, `start_date` and `due_date`, placed after `$schema->string()` and before `->description(...)`, the same order as `ArticleWriteInput::updateSchema()`. Change nothing else in this task: the description texts, the validation rules in run(), the class docblock and the `#[Description]` stay as they are (the description parameter text changes in Task 2). Do not add nullable to any other parameter or any other tool (decision: other tools are out of scope).

In `tests/Feature/Mcp/TaskWriteToolsTest.php` add one test, placed next to the existing test "lists exactly the three task tools to a crm:write token ...", named "advertises null for description, start_date and due_date of update_task in tools/list". Follow the KnowledgeTagToolsTest pattern quoted in the interfaces: token from `taskWriteToolsToken()`, read the tools from `McpHttp::list`, filter the one named update_task, expect exactly one, take its `inputSchema.properties`, and assert that `description`, `start_date` and `due_date` each have `type` equal to `['string', 'null']`, and that `title` still has `type` `'string'` (a guard that only the three fields changed). No new helper function is needed; if one is added it must carry the `taskWriteTools` prefix. Fictional data only.

Commit with a Conventional Commits message per the user's standard, for example `fix(mcp): advertise null for clearable update_task fields`, after `git status`, `git diff --staged` and `scripts/check-sensitive.sh`; never bypass the lefthook hook.
  </action>
  <verify>
    <automated>php -l app/Mcp/Tools/Crm/UpdateTaskTool.php && php -l tests/Feature/Mcp/TaskWriteToolsTest.php && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Mcp/Tools/Crm/UpdateTaskTool.php | grep -cF -- '->nullable()')" -ge 3 && test "$(grep -cF 'inputSchema' tests/Feature/Mcp/TaskWriteToolsTest.php)" -ge 1 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Mcp/Tools/Crm/UpdateTaskTool.php | LC_ALL=C grep -c '[^ -~]')" -eq 0</automated>
    <!-- gate baselines (comment lines filtered): nullable in code [HEAD=0 EXPECT>=3]; inputSchema in TaskWriteToolsTest [HEAD=0 EXPECT>=1]; non-ASCII code lines in UpdateTaskTool, regression guard [HEAD=0 EXPECT==0 @b826efd9 GUARD MUTATION: a typographic dash or quote typed into a parameter description string]; that only the three fields became nullable is proven by the feature test (title stays "string") -->
    <automated>Post-merge on the HEAD branch: ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Mcp/TaskWriteToolsTest.php tests/Feature/Mcp/McpServerTest.php tests/Audit/McpAccessTest.php</automated>
  </verify>
  <done>tools/list shows type ["string", "null"] for the three update_task parameters and "string" for title; the new feature test exists and passes after the merge; no other tool or parameter changed.</done>
</task>

<task type="auto" tdd="true">
  <name>Task 2: get_task keeps link targets as "label (url)" and numbers ordered lists; update_task explains it (WR-03)</name>
  <files>app/Mcp/Support/PlainTextFromHtml.php, tests/Unit/Mcp/PlainTextFromHtmlTest.php, app/Mcp/Tools/Crm/UpdateTaskTool.php, tests/Feature/Mcp/TaskWriteToolsTest.php</files>
  <behavior>
    Input HTML in the stored shape (see interfaces), expected `PlainTextFromHtml::convert()` output:
    - Link with a different label: `<p>See <a href="https://example.com/docs?a&#61;1&amp;b&#61;2" rel="noopener noreferrer nofollow" target="_blank">the docs</a> now</p>` gives `See the docs (https://example.com/docs?a=1&b=2) now`
    - Label equal to the url: `<p><a href="https://example.com/a" target="_blank">https://example.com/a</a></p>` gives `https://example.com/a`
    - Mail link whose label is the address: `<p>Write to <a href="mailto:jane&#64;example.com">jane&#64;example.com</a></p>` gives `Write to jane@example.com`
    - Mail link with another label: `<p>Write to <a href="mailto:jane&#64;example.com">Jane</a></p>` gives `Write to Jane (mailto:jane@example.com)`
    - Empty label: `<p>x <a href="https://example.com/b"></a> y</p>` gives `x https://example.com/b y`
    - No href (dropped by the cleaner): `<p>x <a rel="noopener noreferrer nofollow" target="_blank">label</a> y</p>` gives `x label y`
    - Encoded tag inside the target: `<p>x <a href="https://example.com/?q&#61;&lt;b&gt;">y</a></p>` gives `x y (https://example.com/?q=<b>)` (the decoded target is not eaten by strip_tags)
    - Escaped link markup in text: `<p>&lt;a href="https://example.com"&gt;x&lt;/a&gt;</p>` gives the visible text `<a href="https://example.com">x</a>`
    - Ordered list: `<ol><li>First</li><li>Second</li></ol><p>End</p>` gives "1. First\n2. Second\n\nEnd"
    - Start attribute: `<ol start="3"><li>Third</li><li>Fourth</li></ol>` gives "3. Third\n4. Fourth"
    - Nested ordered in bullets: `<ul><li>a<ol><li>one</li><li>two</li></ol></li><li>b</li></ul><p>End</p>` gives "- a\n  1. one\n  2. two\n- b\n\nEnd"
    - Nested bullets in ordered: `<ol><li>a<ul><li>x</li></ul></li><li>b</li></ol>` gives "1. a\n  - x\n2. b"
    - Unchanged: every existing test of the file keeps passing as written (heading plus bullet list plus paragraph still gives "Example heading\n\n- a\n- b\n\nExample bold & text").
    - Round trip: for each case above, `convert(PlainTextToHtml::convert($first)) === $first` and `convert(RichText::clean(PlainTextToHtml::convert($first))) === $first`, where `$first = convert($html)`. All of these values were checked with a prototype of exactly this algorithm during planning.
  </behavior>
  <action>
Write the tests first (TDD), then the converter, then the texts.

1. Tests in `tests/Unit/Mcp/PlainTextFromHtmlTest.php` (per the WR-03 decision). Add seven tests, keeping all eight existing tests unchanged: (a) a link becomes label (url) with its href decoded once; (b) only the label when the label is the url or the mail address of a mailto link, and label (mailto:...) for another label; (c) only the url for an empty label and only the label for a link without href; (d) an encoded tag inside a link target and escaped link markup in the text both stay visible text; (e) ordered items are numbered from 1 and from the start attribute; (f) nested lists are indented two spaces per level and keep their own numbering; (g) round-trip stability: for the link, mail, start and nested inputs, a second read after PlainTextToHtml gives the same text, and so does a second read after PlainTextToHtml followed by `RichText::clean` (import `App\Domain\Shared\Text\RichText`; it needs no application). Use the inputs and expected outputs of the behavior block verbatim. Follow the file header convention: markup that looks like a payload (the escaped link, the encoded tag in the target) is assembled from fragments at runtime as the existing tests do; plain list and link markup may be literal like the existing heading test. Only example.com URLs and the address jane at example.com; no other domain, name or address. Update the file header comment to mention links and ordered lists.

2. Converter `app/Mcp/Support/PlainTextFromHtml.php` (per the WR-03 decision: pure PHP, no Markdown renderer, no DOM parser). Keep the first two steps and the last steps as they are, and keep the line `$text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');` exactly unchanged, so tags are still stripped before entities are decoded. Insert two new steps, each in its own private static method, in this order after the line-ending normalisation:
   - Links (before the `<br>` step): `preg_replace_callback` over `#<a\b([^>]*)>(.*?)</a\s*>#is`. Find the href in the attribute part with a pattern anchored on start-or-whitespace before `href` (so a `data-href` cannot match), double- or single-quoted. No href or an empty href after trimming: return the inner HTML unchanged. Otherwise compute the url as `trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'))` and, for comparison only, the label as `trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'))`. Return: the url alone when the label is empty; the inner HTML alone when the label equals the url, or when the url starts with `mailto:` (case-insensitive) and the label equals the url without that prefix; otherwise the inner HTML, a space, and the url in parentheses. Every url that is inserted goes in as `htmlspecialchars($url, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8')`: decoded once, escaped again, so it can never form or swallow a tag in strip_tags and the final decode turns it back into the exact target. The inner HTML is never decoded in the output; it goes through the normal strip-then-decode path. No scheme filter is needed: the stored links come from RichText (https, http, mailto only) and the result is plain text.
   - Lists (replacing the current `<li>` step): `preg_replace_callback` over the opening and closing tags of ul, ol and li (`#<(/?)(ul|ol|li)\b([^>]*)>#i`) with a closure that holds a stack of open lists by reference (typed as a list of arrays with `ordered` bool and `next` int). An opening ul pushes an unordered entry; an opening ol pushes an ordered entry whose `next` is the integer of its start attribute (pattern anchored like href, optional quotes, `-?\d{1,9}`), default 1; any other list type attribute is ignored, numbers are always decimal. An opening li returns a newline, two spaces for every open list beyond the first, and the marker: `N. ` from the top ordered entry (then increment its `next`), `- ` for an unordered top or when no list is open (today's behaviour for a stray li). A closing li returns an empty string. A closing ul or ol pops the stack and returns a blank line (two newlines) only when the stack is now empty, otherwise an empty string, so a nested list never splits its parent list into paragraphs.
   - Drop ul and ol from the alternation of the existing block-end regex, because the list step now owns them; the other block ends (p, div, h1-h6, blockquote, pre, table, tr) are unchanged. Do not touch the handling of `</p>` inside list items or of `&nbsp;` (IN-04 is out of scope).
   - Both new steps must keep the previous text when PCRE fails: assign the result of `preg_replace_callback(...) ?? $text`, never cast null to an empty string, so a regex failure can never return an empty description that a later write would store.
   - Rewrite the class docblock in English ASCII: what the read keeps (links as label (url) with the three exceptions, ordered numbering honouring start, nested lists through a stack and two-space indentation, bullets as "- "); the security order (tags stripped first, entities decoded after; a link target is decoded once and escaped again before stripping); that PlainTextToHtml writes links and numbered lines back as plain text (no link element, numbered lines as a paragraph with `<br>`), so a second read gives the same text; that the existing statement about any plain text still holds (paragraphs separated by exactly one blank line, each trimmed); and the one known limit: because PlainTextToHtml trims each paragraph, indentation at the start of a paragraph is not kept, which only happens when a list item holds a block before a nested list. Keep the R-24-15-4 reference and the reference to PlainTextToHtml.

3. Parameter text in `app/Mcp/Tools/Crm/UpdateTaskTool.php` (per the WR-03 decision): replace the `description` parameter text (the one ending with the sentence that starts "Panel formatting") with exactly: The new description as plain text, or null to clear it. Replaces the whole description: read it with get_task first and send its description_fingerprint as description_based_on. get_task shows a link as label (url) and list items as lines starting with "- " or "1. "; what you send is stored as plain paragraphs, so link targets and list markers stay visible text and emphasis is not kept. Keep it a single-quoted PHP string, printable ASCII only. The class docblock and the `#[Description]` of the tool stay unchanged.

4. In `tests/Feature/Mcp/TaskWriteToolsTest.php` add one test, next to the Task 1 test, named "states the link and list read contract in the description parameter of update_task in tools/list": same tools/list filter as Task 1, and assert that `inputSchema.properties.description.description` contains `label (url)`.

5. Host check (no Pest in the worktree): write a throwaway plain PHP script outside the repository at `${TMPDIR:-/tmp}/kokpit-261202-new-check.php` that takes the repository root as its first argument, requires `app/Mcp/Support/PlainTextToHtml.php` and `app/Mcp/Support/PlainTextFromHtml.php` directly, runs every case of the behavior block except the RichText round trip (no vendor here), checks the expected output and the PlainTextToHtml round trip, prints `ok` and exits 0, or prints the failing case name and exits 1. Never commit it.

Commit per the user's Conventional Commits standard, for example `fix(mcp): keep link targets and list numbers in task description reads`, after `git status`, `git diff --staged` and `scripts/check-sensitive.sh`; never bypass the hook.
  </action>
  <verify>
    <automated>php -l app/Mcp/Support/PlainTextFromHtml.php && php -l tests/Unit/Mcp/PlainTextFromHtmlTest.php && php -l app/Mcp/Tools/Crm/UpdateTaskTool.php && php -l tests/Feature/Mcp/TaskWriteToolsTest.php && php "${TMPDIR:-/tmp}/kokpit-261202-new-check.php" "$PWD" && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Mcp/Support/PlainTextFromHtml.php | grep -c 'preg_replace_callback')" -ge 2 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Mcp/Support/PlainTextFromHtml.php | grep -cF '|ul|ol|')" -eq 0 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Mcp/Support/PlainTextFromHtml.php | grep -cF 'html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5')" -ge 1 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Mcp/Tools/Crm/UpdateTaskTool.php | grep -cF 'label (url)')" -ge 1 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Mcp/Tools/Crm/UpdateTaskTool.php | grep -cF 'becomes plain paragraphs')" -eq 0 && test "$(grep -c '^it(' tests/Unit/Mcp/PlainTextFromHtmlTest.php)" -ge 15 && test "$(grep -cF 'RichText::clean' tests/Unit/Mcp/PlainTextFromHtmlTest.php)" -ge 1 && test "$(grep -cF 'label (url)' tests/Feature/Mcp/TaskWriteToolsTest.php)" -ge 1 && test "$(grep -vE '^[[:space:]]*(\*|//|/\*)' app/Mcp/Tools/Crm/UpdateTaskTool.php | LC_ALL=C grep -c '[^ -~]')" -eq 0 && scripts/check-sensitive.sh app/Mcp/Support/PlainTextFromHtml.php tests/Unit/Mcp/PlainTextFromHtmlTest.php app/Mcp/Tools/Crm/UpdateTaskTool.php tests/Feature/Mcp/TaskWriteToolsTest.php</automated>
    <!-- gate baselines (comment lines filtered in app files): preg_replace_callback in code [HEAD=0 EXPECT>=2]; ul and ol in the block-end alternation [HEAD=1 EXPECT==0]; strip-then-decode line, regression guard [HEAD=1 EXPECT>=1 @b826efd9 GUARD MUTATION: splitting or reordering the strip_tags and html_entity_decode line]; 'label (url)' in UpdateTaskTool code [HEAD=0 EXPECT>=1]; old parameter sentence [HEAD=1 EXPECT==0]; it( in unit test [HEAD=8 EXPECT>=15]; RichText::clean in unit test [HEAD=0 EXPECT>=1]; 'label (url)' in TaskWriteToolsTest [HEAD=0 EXPECT>=1]; non-ASCII code lines in UpdateTaskTool, regression guard [HEAD=0 EXPECT==0 @b826efd9 GUARD MUTATION: a typographic dash or quote typed into the new description parameter text] -->
    <automated>Post-merge on the HEAD branch: ddev exec php -d memory_limit=1G vendor/bin/pest tests/Unit/Mcp/PlainTextFromHtmlTest.php tests/Feature/Mcp/TaskWriteToolsTest.php tests/Feature/Mcp/CrmReadToolsTest.php tests/Audit/McpAccessTest.php tests/Arch/McpSeamTest.php</automated>
  </verify>
  <done>get_task reads every behavior case as specified (host script prints ok; the Pest unit tests pass after the merge); the strip-then-decode line is unchanged; PlainTextToHtml and GetTaskTool are untouched; the update_task description parameter text names label (url) and the list markers in printable ASCII and the feature test asserts it.</done>
</task>

</tasks>

<threat_model>
## Trust Boundaries

| Boundary | Description |
|----------|-------------|
| Partner panel -> stored task description | A Partner can write the description (UpdateTaskDescription); RichText::clean keeps only https, http and mailto link targets and encodes attribute values |
| Stored description -> get_task -> Admin AI client | The converter turns stored HTML into plain text for an AI client that also holds write tools; link targets are Partner-controllable text that now becomes visible |
| AI client -> update_task -> stored description | Plain text goes through PlainTextToHtml (escape everything) and RichText::clean; unchanged by this plan |

## STRIDE Threat Register

| Threat ID | Category | Component | Severity | Disposition | Mitigation Plan |
|-----------|----------|-----------|----------|-------------|-----------------|
| T-261202-new-01 | Tampering | PlainTextFromHtml link step | medium | mitigate | The href is decoded once and re-escaped with htmlspecialchars before strip_tags, the inner label stays on the normal strip-then-decode path, and the existing strip-then-decode line is kept verbatim (gate); unit tests prove an encoded tag inside a target and escaped link markup in the text stay visible text |
| T-261202-new-02 | Spoofing | Link label that pretends to be another url | low | mitigate | The target is shown whenever the decoded label differs from the decoded target (exact comparison, only the mailto prefix is ignored), so a deceptive label now reveals its real target to the client instead of hiding it |
| T-261202-new-03 | Denial of service | Regex steps over a description of up to RichText::MAX_LENGTH bytes | low | mitigate | Each new preg_replace_callback falls back to the previous text on a PCRE failure instead of an empty string, so a failed read never yields an empty description that a later write would persist; input is bounded by the 100000-byte limit of RichText |
| T-261202-new-04 | Information disclosure | Link targets now shown to the Admin's AI client | low | accept | The targets are the Admin's own data, already visible to the Admin in the panel; the endpoint is Admin-only (MCP-01, MCP-08) |
| T-261202-new-05 | Elevation of privilege | Partner-written text (now including link targets) read by an AI client holding write tools | medium | transfer | Covered by review warning WR-02, which waits for an owner decision and is explicitly not part of this plan |
| T-261202-new-SC | Tampering | npm/pip/cargo/composer installs | high | accept | No package is installed or upgraded by this plan |
</threat_model>

<verification>
In the worktree (cheap checks only, no migrations, no DB):
- `php -l` on the four touched files passes.
- The throwaway host script `${TMPDIR:-/tmp}/kokpit-261202-new-check.php` prints `ok` for every behavior case and the PlainTextToHtml round trip.
- All grep gates of both tasks hold; `scripts/check-sensitive.sh` is clean on the four files; the commits passed the lefthook hook without any bypass.

After the merge into the HEAD branch (final verdict, in DDEV):
- `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency` (not `--parallel`), plus PHPStan and Pint as usual.
</verification>

<success_criteria>
- WR-01 closed: tools/list advertises description, start_date and due_date of update_task as nullable, proven by a feature test.
- WR-03 closed: get_task keeps link targets as label (url) and numbers ordered lists (start honoured, nested lists via a stack), the update_task description parameter says so, and the unit tests prove the cases, the security order and the round-trip stability, including through RichText::clean.
- WR-02, IN-01 to IN-06, other tools, PlainTextToHtml and GetTaskTool are untouched.
</success_criteria>

<output>
Create `.planning/quick/261202-new-fix-mcp-review-warnings-nullable-task-up/261202-new-SUMMARY.md` when done
</output>
