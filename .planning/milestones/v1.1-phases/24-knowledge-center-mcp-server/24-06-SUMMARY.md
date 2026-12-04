---
phase: 24-knowledge-center-mcp-server
plan: 06
subsystem: api
tags: [mcp, laravel-mcp, knowledge, update-article, tags, optimistic-lock]

requires:
  - phase: 24-knowledge-center-mcp-server
    provides: ArticleReader, KokpitTool, ToolErrors, McpHttp, KnowledgeWriteTools registry, ArticleWriteInput and create_article (plans 24-01 to 24-04)
provides:
  - update_article for every article kind through SaveArticle::update (and UpdateIncidentDetails for hub metadata), with the base version and redaction number required
  - create_tag, a get-or-create of a knowledge tag ignoring letter case and diacritics
  - App\Domain\Knowledge\Actions\CreateKnowledgeTag (handle, canonicalNames)
  - ArticleWriteInput::updateSchema(), updateRules(), forUpdate(), incidentDetails(); tag names of forCreate() and forUpdate() resolved to the stored spelling
  - StaleArticle and InvalidRetrospectiveSection mapped to Czech answers, eleven new mcp.errors texts
affects: [24-07, 24-08, 24-09, 24-10]

actuals:
  tokens: 17800
  tasks: 3
  commits: 3
plan_head_before: 037ffdb1d14ebd805ee3377865f5222829611395
plan_head_after: 8039354ffc22940fb0c1b88852d618b85d7410d1

tech-stack:
  added: []
  patterns:
    - "Kind rules of an update are decided by the stored kind in ArticleWriteInput::forUpdate(), never by an argument"
    - "Hub metadata and the versioned save run in one DB::transaction in the tool"
    - "Tag names go through CreateKnowledgeTag::canonicalNames() before ArticleClassification::from()"

key-files:
  created:
    - app/Mcp/Tools/Knowledge/UpdateArticleTool.php
    - app/Mcp/Tools/Knowledge/CreateTagTool.php
    - app/Domain/Knowledge/Actions/CreateKnowledgeTag.php
    - tests/Feature/Mcp/UpdateArticleToolTest.php
    - tests/Feature/Mcp/KnowledgeTagToolsTest.php
  modified:
    - app/Mcp/Support/ArticleWriteInput.php
    - app/Mcp/Support/ToolErrors.php
    - app/Mcp/Tools/Knowledge/KnowledgeWriteTools.php
    - lang/cs/mcp.php
    - tests/Arch/KnowledgeSeamTest.php

key-decisions:
  - "A null value sent for a field a kind does not take (links or tags on a sub-page or retrospective, hub fields on another kind) is treated as not given, so a client that sends every optional field as null is not refused; a non-null value is refused in Czech"
  - "tags null keeps the stored tags like an omitted tags; only a list (including the empty list) replaces them"
  - "A retrospective updated without any given section keeps its stored body byte for byte instead of recomposing it, so a title-only change never creates a version out of a formatting difference"
  - "update_article result carries details_changed between outcome and version, as the plan lists it"

patterns-established:
  - "get-or-create under pg_advisory_xact_lock on kokpit_search_text(name), the CreateRetrospective idiom"

requirements-completed: [MCP-03, MCP-04, MCP-07]

duration: 35min
completed: 2026-12-02
status: complete
commits: 3
---

# Phase 24 Plan 06: update_article and create_tag Summary

**update_article changes any knowledge article kind through SaveArticle with a required base version and redaction number, and create_tag plus canonical tag names stop the AI client from creating near-duplicate knowledge tags.**

## Performance

- **Duration:** about 35 min
- **Started:** 2026-12-02T09:11:00Z
- **Completed:** 2026-12-02T09:47:00Z
- **Tasks:** 3
- **Files modified:** 10 (5 created, 5 modified)

## Accomplishments

- update_article reads the stored kind and applies its rules: a general article changes folder, client, project and tags; an incident hub client, project, tags and its incident metadata (time, zone, severity, status, affected system); a sub-page title and body; a retrospective title and the four sections. Everything else for a kind is a Czech refusal before any write.
- A stale base version answers the Czech text naming the current version, a redaction since the read answers the redaction text, and nothing is written in either case.
- mark_sensitive can only mark, the share flag is never named or returned, the secret-guard acknowledgment is a constant false, and a sensitive, archived, unknown or malformed id (also a sub-page of an archived or sensitive hub) answers the one not-found text.
- create_tag returns the existing knowledge tag for a case or diacritics variant (created false) and creates a knowledge tag next to a client or project tag of the same name; no activity row.
- create_article and update_article resolve the given tag names to the stored spelling, and a tags-only update returns classification_changed with no version and an untouched edit time.

## Task Commits

1. **Task 1: Tracer - update with the version read, stale refusal** - `333dd642` (feat)
2. **Task 2: Every kind, links, sensitivity and the guard** - `b2036f8f` (feat)
3. **Task 3: Knowledge tags - create_tag and canonical names** - `8039354f` (feat)

The tracer is production quality and was executed like an auto task. Its own `<verify>` (the Pest file) runs only after the wave merge in DDEV, so the tracer feedback gate re-run happens there; in the worktree only `php -l`, the plan greps, Pint and `scripts/check-sensitive.sh` could run, and all passed.

## Files Created/Modified

- `app/Mcp/Tools/Knowledge/UpdateArticleTool.php` - update_article; one DB::transaction around SaveArticle::update and UpdateIncidentDetails
- `app/Mcp/Tools/Knowledge/CreateTagTool.php` - create_tag, idempotent annotation, no idempotency key
- `app/Domain/Knowledge/Actions/CreateKnowledgeTag.php` - get-or-create under an advisory lock, `canonicalNames()`
- `app/Mcp/Support/ArticleWriteInput.php` - update schema, rules, kind rules, section composition, hub details, canonical tag names
- `app/Mcp/Support/ToolErrors.php` - StaleArticle and InvalidRetrospectiveSection mapping
- `lang/cs/mcp.php` - the eleven Czech texts of R-24-06-4
- `app/Mcp/Tools/Knowledge/KnowledgeWriteTools.php` - registers both tools
- `tests/Feature/Mcp/UpdateArticleToolTest.php` (22 tests) and `tests/Feature/Mcp/KnowledgeTagToolsTest.php` (7 tests)
- `tests/Arch/KnowledgeSeamTest.php` - UpdateArticleTool added to the reviewed reporters of `redaction_no`

## Decisions Made

See key-decisions in the frontmatter. In short: a null for a field a kind does not take is ignored (a non-null one is refused), `tags: null` keeps the stored tags, and a retrospective without a given section keeps its stored body as it is.

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 2 - Missing critical functionality] Reviewed list of the knowledge seam test**
- **Found during:** Task 1
- **Issue:** the result of update_article names the key `'redaction_no' =>`, which tests/Arch/KnowledgeSeamTest.php flags unless the file is on its reviewed list of reporters; without the entry the Arch suite fails.
- **Fix:** added `app/Mcp/Tools/Knowledge/UpdateArticleTool.php` to the `redaction_no` list and updated the comment ("three MCP tools only report the counter"). The tool never writes the column.
- **Files modified:** tests/Arch/KnowledgeSeamTest.php (not in the plan's `files_modified`)
- **Commit:** 333dd642

**2. [Rule 1 - Bug avoided] Retrospective body kept when no section is given**
- **Found during:** Task 2
- **Issue:** composing the sections of the stored body on every update would rewrite a stored body that differs only in formatting from the canonical form, so a title-only update would create a version.
- **Fix:** forUpdate() composes only when at least one section is given; otherwise the stored body is passed unchanged.
- **Files modified:** app/Mcp/Support/ArticleWriteInput.php
- **Commit:** b2036f8f

**3. [Rule 2 - Missing critical functionality] A classification is never built for a sub-page or retrospective**
- **Found during:** Task 2
- **Issue:** a client that sends `client_id: null` (all optional fields as null) to a sub-page would reach SaveArticle with a classification, which throws InvalidArgumentException (a general failure) for those kinds.
- **Fix:** forUpdate() returns a null classification for those kinds; a given non-null value is refused with the Czech `classification_not_allowed` text beforehand.
- **Commit:** b2036f8f

**4. Order of the work inside the commits** - the Czech texts for every error (all eleven keys) and both ToolErrors mappings landed in the Task 1 commit because they are one change set; Task 2 therefore touched only the builder, the tool and the tests.

---

**Total deviations:** 3 auto-fixed, 1 note. **Impact:** none on the contract; the plan's behaviors are unchanged.

## Issues Encountered

- No vendor directory and no database in the worktree: the Pest files, PHPStan and the full suite could not run (project rule: they run after the wave merge in DDEV). Verified here: `php -l` on every touched file, the plan's greps and acceptance counts, Pint (`--test`, passed, using the main checkout's binary), `scripts/check-sensitive.sh`, and the lefthook pre-commit (sensitive-content, gitleaks) on each commit.
- PHPStan was not run. Points to look at in the post-merge run: the closure return docblock `array{0: SaveResult, 1: bool}` in UpdateArticleTool, and `Tag::findOrCreate()` (union return type) narrowed with `instanceof Tag` in CreateKnowledgeTag.

## Post-merge checks to run (DDEV, one process at a time, never `--parallel`)

- `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Mcp/UpdateArticleToolTest.php tests/Feature/Mcp/KnowledgeTagToolsTest.php tests/Feature/Mcp/CreateArticleToolTest.php tests/Feature/Knowledge/KnowledgeArticleTagsTest.php tests/Arch`
- Assumptions that only the run can confirm: the `kokpit_search_text(tags.name ->> ?::text) = kokpit_search_text(?::text)` comparison on the JSON name column (research Assumption A4; the first test of KnowledgeTagToolsTest pins it), the `date_format:Y-m-d\TH:i:sP` rule on the hub `occurred_at`, and that an `updated` activity row of the update carries `token_id`.
- The seam test note: the new file names `'redaction_no' =>` and is on the reviewed list; no other new file names a guarded column as an array key.

## Known Stubs

None.

## Threat Flags

None. The two new surfaces (update_article, create_tag) are the ones in the plan's threat register (T-24-25 to T-24-30); every mitigation is implemented and covered by a test.

## Self-Check: PASSED

- FOUND: app/Mcp/Tools/Knowledge/UpdateArticleTool.php, app/Mcp/Tools/Knowledge/CreateTagTool.php, app/Domain/Knowledge/Actions/CreateKnowledgeTag.php, tests/Feature/Mcp/UpdateArticleToolTest.php, tests/Feature/Mcp/KnowledgeTagToolsTest.php
- FOUND commits: 333dd642, b2036f8f, 8039354f
