---
phase: 24-knowledge-center-mcp-server
plan: 03
subsystem: api
tags: [mcp, laravel-mcp, knowledge, search, folders, tags]
requires:
  - phase: 24-knowledge-center-mcp-server
    provides: KokpitTool, ArticleReader (PD-24-15 base), McpHttp, KnowledgeReadTools registry (plans 24-01, 24-02)
provides:
  - search_knowledge, list_recent and list_folders_and_tags in the knowledge:read registry
  - App\Mcp\Support\KnowledgeHits (page mapper, plain snippets, shared filter schema and rules)
  - FolderTree::loadCounting(Builder) and App\Domain\Knowledge\Queries\KnowledgeTagCounts::for(Builder)
affects: [24-04, 24-05, 24-06, 24-10]

actuals:
  tokens: 27000
  tasks: 3
  commits: 3
plan_head_before: db400af9c54b0ce5f0e28dede646c041ec514d79
plan_head_after: ca353cd8dda7fea4f41d678ab1d2c3240bd4718c

tech-stack:
  added: []
  patterns:
    - "Every MCP read starts from ArticleReader::base() and only adds predicates (KnowledgeSearch::within, FolderTree::loadCounting, KnowledgeTagCounts::for)"
    - "Filter schema and validation rules shared by search_knowledge and list_recent in KnowledgeHits; each tool still calls SearchFilters::fromInput itself"

key-files:
  created:
    - app/Mcp/Support/KnowledgeHits.php
    - app/Mcp/Tools/Knowledge/SearchKnowledgeTool.php
    - app/Mcp/Tools/Knowledge/ListRecentTool.php
    - app/Mcp/Tools/Knowledge/ListFoldersAndTagsTool.php
    - app/Domain/Knowledge/Queries/KnowledgeTagCounts.php
    - tests/Feature/Mcp/KnowledgeReadToolsTest.php
  modified:
    - app/Mcp/Tools/Knowledge/KnowledgeReadTools.php
    - app/Domain/Knowledge/Queries/FolderTree.php

key-decisions:
  - "An empty search query is valid: the rule is present+nullable (not required), so the call returns no hits instead of a field error"
  - "Filter schema and rules live in KnowledgeHits (one place) instead of being copied into both tools"
  - "Tag counts join taggables through the Eloquent builder (alias kt); tags are ordered by the Czech collation of the JSON name for the app locale"

requirements-completed: [MCP-02]

coverage:
  - id: D1
    description: "search_knowledge returns the Phase 22 search with filters and pages of 20, plain snippets, never hidden articles"
    requirement: MCP-02
    verification: []
    human_judgment: true
    rationale: "Pest tests are written (KnowledgeReadToolsTest) but run only after the merge into the HEAD branch in DDEV (worktree rule); no worktree run was possible"
  - id: D2
    description: "list_recent lists visible knowledge newest first with the same filters; sub-pages only for kind incident_page"
    requirement: MCP-02
    verification: []
    human_judgment: true
    rationale: "Pest tests are written but run only after the merge in DDEV"
  - id: D3
    description: "list_folders_and_tags returns the folder tree and knowledge tags with visible-only counts; panel counts unchanged"
    requirement: MCP-02
    verification: []
    human_judgment: true
    rationale: "Pest tests are written but run only after the merge in DDEV"

duration: 40min
completed: 2026-12-02
status: complete
---

# Phase 24 Plan 03: Search, recent listing, folders and tags Summary

**An Admin's knowledge:read MCP client can search knowledge (Czech, diacritics-insensitive, filtered, 20 per page, plain-text snippets), list the newest knowledge, and read the folder tree and knowledge tags with counts of visible articles only.**

## Accomplishments

- `KnowledgeHits::page()` maps a page of `SearchHit` to `items` (article_id, kind, title, snippet, matched_section, incident, page_type, hub_id, folder_id, client_id, project_id, edited_at in UTC ISO-8601) plus `page`, `per_page`, `total`, `last_page`; `plain()` strips tags and decodes entities. It also holds the filter schema (kind, tag, folder, client, project, page) and validation rules both listing tools use.
- `search_knowledge` and `list_recent` run `KnowledgeSearch::within(ArticleReader::base())`, so a sensitive or archived article and a sub-page of a sensitive or archived hub are not found, counted or quoted. Filters go through `SearchFilters::fromInput`, so a forged id is dropped silently as in the panel.
- `FolderTree::loadCounting(Builder)` counts general articles over a caller-scoped builder; `load()` is now `loadCounting(KnowledgeArticle::query())` and keeps the panel counts (the sensitive article is still counted for the Admin).
- `KnowledgeTagCounts::for(Builder)` lists every knowledge-type tag (never client, project or task tags) in Czech order with `count(distinct article)` over the given builder; a tag with no visible article has count 0.
- `list_folders_and_tags` returns `folders` (id, parent_id, name, path, depth, count) and `tags`.
- `KnowledgeReadTools::CLASSES` now lists the four read tools. `KnowledgeReadToolsTest` has 13 cases covering the tracer (diacritics-free search, hidden sensitive / archived / hidden-hub sub-page canaries, ability gating), paging against the panel search, every filter, forged filters, empty and 300-character queries, list_recent order, sub-page rule, folder and tag counts, Czech tag order, other tag types, and tool-list gating.

## Task Commits

1. **Task 1: Tracer - search_knowledge** - `f49ea46c` (feat)
2. **Task 2: list_recent, filters and paging tests** - `50c65f56` (feat)
3. **Task 3: list_folders_and_tags, loadCounting, KnowledgeTagCounts** - `ca353cd8` (feat)

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 1 - Bug] Empty query must not be a validation error**
- **Found during:** Task 1
- **Issue:** R-24-03-2 says `query` required, but the behavior list (Task 2) demands that an empty query returns zero items without an error; Laravel `required` rejects an empty string.
- **Fix:** rule `present, nullable, string, max:1000` (the key must be sent, an empty value is accepted); the schema still marks it required for clients.
- **Files modified:** app/Mcp/Tools/Knowledge/SearchKnowledgeTool.php
- **Commit:** f49ea46c

**2. [Rule 3 - Blocking] Pint style fix**
- **Found during:** Task 3 (host Pint run in check-only mode against the worktree files)
- **Issue:** `method_argument_space` in SearchKnowledgeTool committed in Task 1/2.
- **Fix:** applied Pint to that one file; the change is part of the Task 3 commit.
- **Commit:** ca353cd8

**Total deviations:** 2 auto-fixed. **Impact:** none on scope.

## Issues Encountered

- No Pest or PHPStan run was possible (no `vendor/` in the worktree, project rules). Verified here: `php -l` on every touched file, the plan greps (all at the expected counts), `scripts/check-sensitive.sh` clean, Pint check clean via the host binary, lefthook hook (sensitive-content, gitleaks) passed on each commit.
- Risks to check first after the merge: (1) `KnowledgeReadToolsTest` as a whole; (2) the Czech ordering SQL in `KnowledgeTagCounts` (`(tags.name ->> ?::text) COLLATE "cs-CZ-x-icu"`, key = app locale) and the `Tag::findOrCreate` calls in the tag-type test; (3) the snippet assertion (no `<`, `>` or entity in the plain snippet) depends on `SearchSnippet` output for a plain body; (4) the join in `KnowledgeTagCounts` over `ArticleReader::base()` (orWhereHas parent plus `taggables as kt`); (5) `FolderTreeTest`, `FolderTreeListTest`, `QueryEscapeHatchTest`; (6) PHPStan on `KnowledgeHits::page()` (property types) and `KnowledgeTagCounts`; (7) `McpServerTest` registry walk (three new tools, all KnowledgeRead, WRITES false).

## Known Stubs

None.

## Threat Flags

None beyond the plan's threat model (T-24-11 to T-24-14 mitigated by the shared visibility base, the same-word canary tests and the knowledge-only tag query).

## Self-Check: PASSED

All six created files exist, commits `f49ea46c`, `50c65f56` and `ca353cd8` are in the branch history, and the acceptance greps printed the expected counts. The Pest commands of the plan are not run (post-merge only).
