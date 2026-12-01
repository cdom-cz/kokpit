---
phase: 22-knowledge-search
verified: 2026-12-01T20:30:00Z
status: passed
score: 5/5 must-haves verified
covered_files:
  - ".planning/phases/22-knowledge-search/22-01-PLAN.md"
  - ".planning/phases/22-knowledge-search/22-01-SUMMARY.md"
  - ".planning/phases/22-knowledge-search/22-02-PLAN.md"
  - ".planning/phases/22-knowledge-search/22-02-SUMMARY.md"
  - ".planning/phases/22-knowledge-search/22-03-PLAN.md"
  - ".planning/phases/22-knowledge-search/22-03-SUMMARY.md"
  - ".planning/phases/22-knowledge-search/22-04-PLAN.md"
  - ".planning/phases/22-knowledge-search/22-04-SUMMARY.md"
  - ".planning/phases/22-knowledge-search/22-05-PLAN.md"
  - ".planning/phases/22-knowledge-search/22-05-SUMMARY.md"
  - ".planning/phases/22-knowledge-search/22-06-PLAN.md"
  - ".planning/phases/22-knowledge-search/22-06-SUMMARY.md"
  - "app/Console/Commands/DeployVerifyCommand.php"
  - "app/Domain/Knowledge/Exceptions/KnowledgeSearchFailed.php"
  - "app/Domain/Knowledge/Queries/KnowledgeSearch.php"
  - "app/Domain/Knowledge/Queries/SearchFilters.php"
  - "app/Domain/Knowledge/Queries/SearchHeadlines.php"
  - "app/Domain/Knowledge/Queries/SearchHit.php"
  - "app/Domain/Knowledge/Queries/SearchQuery.php"
  - "app/Domain/Knowledge/Support/SearchConfiguration.php"
  - "app/Domain/Knowledge/Support/SearchSnippet.php"
  - "app/Filament/Pages/KnowledgeSearchPage.php"
  - "database/migrations/2026_11_29_000100_add_knowledge_search_document.php"
  - "database/migrations/2026_11_29_000200_add_knowledge_search_row_text.php"
  - "resources/css/kokpit-search.css"
  - "resources/views/filament/knowledge/search-result.blade.php"
  - "resources/views/filament/pages/knowledge-search.blade.php"
  - "tests/Isolation/KnowledgeSearchVisibilityTest.php"
  - "tests/Support/ChannelProbe.php"
  - "tests/Support/PartnerMatrix.php"
covered_digest: "v4:sha256:6c7d3398e342393af9230e65ebe9f179c7a87df6e9462a58153eb45e09012e24"
behavior_unverified: 0
overrides_applied: 0
re_verification:
  previous_status: human_needed
  previous_score: 5/5
  gaps_closed: []
  gaps_remaining: []
  regressions: []
---

# Phase 22: Knowledge Search Verification Report

**Phase Goal:** Admin finds any piece of knowledge, including incident sub-pages and technical text, from one dedicated search page that tolerates missing diacritics and never shows a result the viewer may not see
**Verified:** 2026-12-01
**Status:** passed
**Re-verification:** Yes, regenerated after `tests/Support/ChannelProbe.php` and `tests/Support/PartnerMatrix.php` changed since the previous run (the previous report had no `gaps:` section; all truths were re-checked against the current code, not only the changed files)

Verifier note: the previous report (2026-11-29) could not run DB-backed tests. This run did run them in DDEV (named files only, never the full suite; the orchestrator separately reports the full Pest suite at 9312 passed and 158 failed in unrelated areas, all of which pass on rerun, with no Knowledge test failing). The three former human items are now closed by `22-UAT.md` (3 passed, 0 issues), so the status moved from `human_needed` to `passed`.

## Goal Achievement

### Observable Truths (ROADMAP success criteria)

| # | Truth | Status | Evidence |
|---|-------|--------|----------|
| 1 | A Knowledge search page in the Knowledge group returns matching articles, while the Filament global search in the panel header shows no knowledge results | VERIFIED | `KnowledgeSearchPage` exists (553 lines), `$navigationSort = 40` (after the three resources), `search()` runs `KnowledgeSearch::forViewer()`. Only `ClientResource`, `ProjectResource` and `TaskResource` set `$isGloballySearchable = true`; no knowledge resource does. Test "keeps knowledge out of the header search while the page finds it" passes in `KnowledgeSearchPageTest`. |
| 2 | Query without diacritics or in other case finds accented text, a word prefix finds the full word, a title match ranks above a body-only match | VERIFIED | Migration `2026_11_29_000100` creates `public.kokpit_cs` and the generated weighted `search_vector` (title A, body B, row sections C) with a GIN index; `KnowledgeSearch` uses `to_tsquery('public.kokpit_cs', ...)` with prefix `:*` and a lexicographic ordering (incident number, title tier, `ts_rank_cd`, `edited_at`, id). `KnowledgeSearchQueryTest` passes in DDEV, including the case-folded, unaccented, decomposed and prefix queries and "lists the title match above an article that repeats the word 50 times only in its body". `DeployVerifyCommand` lines 156 and 160 check `SearchConfiguration::isAvailable()` and `foldsCzech()`. |
| 3 | Highlighted snippets, markup escaped never rendered, filter by kind, tag, folder, client and project | VERIFIED | `<mark` is written in exactly one place (`SearchSnippet.php:318`, after `e()` escaping of the segment); neither search view contains `{!!`. `SearchFilters::fromInput()` validates and drops forged values (the `withTrashed()` calls in `SearchFilters` only check that a client or project id exists, they are not on the knowledge scope). `KnowledgeSearchSnippetTest`, `SearchFiltersTest`, `KnowledgeSearchPageTest` and `KnowledgeSearchQueryTest` pass (hostile corpus, forged markers, each filter, forged filter values). |
| 4 | Search finds incident sub-pages (still out of every list) and text inside code blocks, paths and shell commands | VERIFIED | Sub-pages are `knowledge_articles` rows returned by `search()` and excluded from `recent()` and filtered lists unless the kind asks. Migration `2026_11_29_000200` keeps hub row text in capped columns by triggers with backfill and adds six trigram GIN indexes; the trigram leg runs for words of 3 or more characters. Tests pass for the `/Users/example/` path segment, `.env.example`, `--max-count` variants, a word that only a row holds (the hub is returned, never the row), a deleted row, and a literal `%` or `_`. |
| 5 | Results follow the viewer's visibility, proven with canary articles; the page is declared in the Partner permission matrix | VERIFIED | `KnowledgeSearch` only adds predicates to `KnowledgeArticle::query()`; no `withoutGlobalScope` or `withTrashed` in `Queries/`. The page carries `#[AccessRule(Audience::AdminOnly, ...)]` with `EnforcesPageAccessRule`. `tests/Support/PartnerMatrix.php:238` declares `KnowledgeSearchPage::class` admin true, partner false; `ChannelProbe::knowledgeSearchSegments()` (called from `uiSegments()`, line 799) requests the page with every needle as Partner A, expects 403, and asserts the Livewire component is forbidden. DDEV runs: `KnowledgeSearchVisibilityTest` 7 of 7 pass (Admin finds live canaries only; guest, both Partners, Partner without client and role-less user get no row and no count; replayed headline ids return nothing; 403 on page and component; existing and absent canaries answered identically), `tests/Audit/ChannelMatrixTest.php` 308 passed, `AccessMatrixTest` and `KnowledgeCanaryAuditTest` 146 passed. |

**Score:** 5/5 roadmap success criteria verified (0 present, behavior-unverified). All plan-level truths of 22-01 to 22-06 were read against the code; none failed.

### Plan-level truths and prohibitions (summary)

| Item | Status | Evidence |
|------|--------|----------|
| 22-01 menu order, URL `q`, pages of 20, count line, NFC and 200 code point cap, per-kind result links | VERIFIED | `KnowledgeSearchPage` (`#[Url] q`, `WithPagination`, per-kind `resultUrl()`), `KnowledgeSearch::PER_PAGE`, `SearchQuery::MAX_LENGTH`; `KnowledgeSearchPageTest` passes. |
| 22-01 prohibition: no query, snippet or article text leaves the instance | VERIFIED | No HTTP client use in the page, `Queries/`, `SearchSnippet` or the migrations; all work is PostgreSQL. Judgment-tier, non-authoritative LLM-judge verdict: resolved, no flag. |
| 22-02 trigger sync without touching `edited_at`, `version_no`, activity | VERIFIED | Trigger functions update only the four search columns; `KnowledgeSearchSchemaTest` exists. |
| 22-02 short-query and no-words notices, `INC-NNNN` first | VERIFIED | `notice()` on the page and incident tier in the ordering; covered by `KnowledgeSearchPageTest` and `KnowledgeSearchQueryTest`. |
| 22-03 sentinel safety, section badge, fragment windows, ellipses, row layout | VERIFIED | `SearchSnippet`, `SearchHeadlines` (visible page ids only), row partial; `KnowledgeSearchSnippetTest` passes. |
| 22-03 browser-level light and dark mark contrast (backstop) | VERIFIED (human) | `22-UAT.md` test 1: pass. |
| 22-04 URL state, forged values dropped, help and recent lists, empty states, reset, loading | VERIFIED | `SearchFilters`, page `mount()`, `search()`, `resetSearch()`, view states; `KnowledgeSearchPageTest` and `SearchFiltersTest` pass. |
| 22-04 failure behavior: danger toast, empty list area, content-free report | VERIFIED | The page reports `KnowledgeSearchFailed::from($e)` (class and SQLSTATE only, original not chained); covered by tests in the query and page test files. |
| 22-04 prohibition: query, matched text and snippets never in activity log, application log, error report | VERIFIED | No `Log::`, `activity()` or `logger()` in the page, query classes or `SearchSnippet`. Judgment-tier, non-authoritative LLM-judge verdict: resolved, no flag. |
| 22-05 canary proof and Partner channel probe | VERIFIED | Test file and probe segment exist and pass; the two planned mutation checks were run and passed (`22-UAT.md` test 3). |
| 22-06 `kokpit:deploy:verify` sixth check, README, CONTRIBUTING | VERIFIED | `DeployVerifyCommand` reads the configuration through `SearchConfiguration`; the command is registered (`artisan list`). Documentation holds only fictional sample text. |

### Required Artifacts

| Artifact | Status | Details |
|----------|--------|---------|
| `database/migrations/2026_11_29_000100_add_knowledge_search_document.php` | VERIFIED | 119 lines; `kokpit_cs`, section columns with CHECKs, generated `search_vector`, GIN index. |
| `database/migrations/2026_11_29_000200_add_knowledge_search_row_text.php` | VERIFIED | 163 lines; refresh and trigger functions, triggers, backfill, trigram indexes. |
| `app/Domain/Knowledge/Queries/{KnowledgeSearch,SearchQuery,SearchFilters,SearchHeadlines,SearchHit}.php` | VERIFIED | Substantive (365, 221, 225, 319, 29 lines), used by the page. |
| `app/Domain/Knowledge/Support/{SearchSnippet,SearchConfiguration}.php` | VERIFIED | Snippet used by `SearchHeadlines` and `KnowledgeSearch::recent()`; configuration used by `DeployVerifyCommand`. |
| `app/Domain/Knowledge/Exceptions/KnowledgeSearchFailed.php` | VERIFIED | Used in the page's catch. |
| `app/Filament/Pages/KnowledgeSearchPage.php` | VERIFIED | Admin-only, last Knowledge item. |
| `resources/views/filament/pages/knowledge-search.blade.php`, `resources/views/filament/knowledge/search-result.blade.php`, `resources/css/kokpit-search.css` | VERIFIED | Present, no `{!!`, stylesheet registered as an asset. |
| `tests/Isolation/KnowledgeSearchVisibilityTest.php`, `tests/Support/ChannelProbe.php`, `tests/Support/PartnerMatrix.php` | VERIFIED | Present and still contain the search declarations after the later Phase 23 edits to the two support files. |

### Key Link Verification

| From | To | Status | Details |
|------|----|--------|---------|
| Page `mount()` and `search()` | `SearchFilters::fromInput` | WIRED | Re-validated on every render. |
| `KnowledgeSearch::applyFilters` | `FolderTree` subtree ids | WIRED | Folder ids come from `SearchFilters`, never from the URL. |
| `KnowledgeSearch::search` | `SearchHeadlines::for(scoped, ids, query)` | WIRED | Page ids only, same scoped builder. |
| `SearchHeadlines` | `SearchSnippet::fromHeadline/fromFragment` | WIRED | |
| Page `getViewData` | `KnowledgeSearchFailed::from` | WIRED | |
| Row triggers | `kokpit_refresh_incident_search_text` | WIRED | |
| `DeployVerifyCommand` | `SearchConfiguration` | WIRED | |
| `ChannelProbe::uiSegments` | `knowledgeSearchSegments` | WIRED | Line 799 calls it; the segment uses `KnowledgeSearchPage::getUrl(['q' => term])` and `Livewire::test()->assertForbidden()`. |

### Data-Flow Trace (Level 4)

| Artifact | Data variable | Source | Real data | Status |
|----------|---------------|--------|-----------|--------|
| Result rows | `SearchHit` list | `knowledge_articles` via the scoped Eloquent builder; snippets from `ts_headline` on the page ids | Yes | FLOWING |
| Recent and filtered lists | `body_opening` | `left(body_md, 400)` on the scoped builder | Yes | FLOWING |
| Filter selects | tag, folder, client, project options | tag, folder tree, client and project queries | Yes | FLOWING |

### Behavioral Spot-Checks

| Behavior | Command | Result | Status |
|----------|---------|--------|--------|
| Search query, page, snippet, filter and visibility behavior | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/KnowledgeSearchQueryTest.php tests/Feature/Knowledge/KnowledgeSearchPageTest.php tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php tests/Feature/Knowledge/SearchFiltersTest.php tests/Isolation/KnowledgeSearchVisibilityTest.php` | 158 passed (27517 assertions) | PASS |
| Partner channel probe incl. the search segment | `... pest tests/Audit/ChannelMatrixTest.php` | 308 passed | PASS |
| Partner matrix declaration of the page | `... pest tests/Audit/AccessMatrixTest.php tests/Audit/KnowledgeCanaryAuditTest.php` | 146 passed | PASS |

### Probe Execution

Step 7c: SKIPPED. The phase declares no `scripts/*/tests/probe-*.sh`; the Partner channel probe is a Pest Audit test, run above.

### Requirements Coverage

| Requirement | Source plans | Description | Status | Evidence |
|-------------|--------------|-------------|--------|----------|
| SRCH-01 | 22-01 | A dedicated knowledge search page exists, separate from the Filament global search | SATISFIED | Page `knowledge-search`; no knowledge resource in the global search; matrix row. |
| SRCH-02 | 22-01, 22-02, 22-06 | Ignores diacritics and case, prefix matching, titles ranked above body text | SATISFIED | `kokpit_cs`, weighted vector, lexicographic ranking, deploy readiness check. |
| SRCH-03 | 22-03, 22-04, 22-05 | Snippets and filters (kind, tag, folder, client, project), respects the viewer's visibility | SATISFIED | `SearchSnippet`, `SearchFilters`, canary isolation test, Partner channel probe. |
| SRCH-04 | 22-01, 22-02 | Finds incident sub-pages and the content of code, paths and commands | SATISFIED | Sub-pages in the same table, trigram leg, row text triggers. |

Plan frontmatter declares SRCH-01 to SRCH-04 (22-01: SRCH-01, 02, 04; 22-02: SRCH-02, 04; 22-03, 22-04, 22-05: SRCH-03; 22-06: SRCH-02), the ROADMAP entry lists the same four, and REQUIREMENTS.md maps exactly these four to Phase 22. No orphaned requirement. REQUIREMENTS.md still shows the four as unchecked and `Pending` (lines 50 to 53 and 140 to 143); updating the checkboxes and the traceability status is a tracking step for the orchestrator, not a code gap.

### Anti-Patterns Found

Debt-marker scan (`TBD`, `FIXME`, `XXX`, `TODO`, `HACK`) over the phase's query, support, exception, page, view, migration, stylesheet and isolation-test files: no match. No placeholder returns, empty handlers or hardcoded empty props reach rendering.

| File | Line | Pattern | Severity | Impact |
|------|------|---------|----------|--------|
| (none) | | | | |

### Deviations noted (not gaps)

- UI-SPEC "keep the previous results on failure" is not implemented: on failure the list area is empty and a danger toast shows (a deliberate decision recorded in the plan, because keeping results would need them in public Livewire state). The roadmap criteria do not require it.

### Human Verification Required

None open. The three items of the previous report (mark contrast and escaped markup in light and dark mode, result row appearance at the three Filament breakpoints, mutation checks of plan 22-05) were completed in `22-UAT.md`: 3 passed, 0 issues. `22-SECURITY.md` reports `threats_open: 0`; `22-REVIEW.md` and `22-REVIEW-DISPOSITION.md` exist.

### Gaps Summary

No gaps. All five roadmap success criteria and all plan-level truths are implemented, substantive, wired and backed by passing tests run in this verification; SRCH-01 to SRCH-04 are accounted for.

---

_Verified: 2026-12-01_
_Verifier: Claude (gsd-verifier)_
