---
phase: 22-knowledge-search
verified: 2026-11-29T00:00:00Z
status: human_needed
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
covered_digest: "v4:sha256:e41b0be15a3a06afc0d5c78d5356d6d268b289ce7c0565054d85cd22ce874d91"
behavior_unverified: 0
overrides_applied: 0
human_verification:
  - test: "Open the search page in a real browser in light mode and in dark mode and search a fictional word that appears in the body of an article that also contains raw HTML and a script tag as text."
    expected: "The snippet shows the tag and script text as visible characters, only the matched word is highlighted by the mark element, and the mark contrast (text on the highlight background) is readable in both modes."
    why_human: "Mark contrast and the look of a result row in light and dark mode are visual; the tests prove the markup (only mark is live, everything else escaped) but not legibility. This is the browser-level backstop of 22-03."
  - test: "Look at a populated result list (kind badge, location line, client and project, title clamped to 2 lines, snippet clamped to 3 lines, a long unbroken path or command) at the three Filament breakpoints, in light and dark mode."
    expected: "Rows read cleanly, long unbroken text wraps instead of overflowing, the section badge Shoda v: is legible, the loading dimming and the empty states look as UI-SPEC describes."
    why_human: "Row appearance is visual; tests assert class names and clamp CSS, not the rendered result."
  - test: "Mutation checks of plan 22-05 that were not run: (1) temporarily remove the scope from KnowledgeSearch::forViewer() (use a builder without the model scope) and run tests/Isolation/KnowledgeSearchVisibilityTest.php, (2) change the expected 403 of the search segment in tests/Support/ChannelProbe.php to 200 and run the Audit channel test."
    expected: "Both mutations turn the respective test red (the canary proof and the channel probe bite); revert afterwards."
    why_human: "The proof that the canary tests can fail was planned but not executed. Requires DDEV and a database, which the verifier does not have. Optional hardening, not a goal blocker."
---

# Phase 22: Knowledge Search Verification Report

**Phase Goal:** Admin finds any piece of knowledge, including incident sub-pages and technical text, from one dedicated search page that tolerates missing diacritics and never shows a result the viewer may not see
**Verified:** 2026-11-29
**Status:** human_needed
**Re-verification:** No, initial verification

Verifier constraints: DB-backed tests cannot run in this verifier. Truths below were checked by reading the code and by enumerating the tests that exercise them (names and assertions read). The orchestrator reports the full Pest suite (Unit, Arch, Feature, Isolation 9177 tests, Audit 693, Concurrency 34), PHPStan and Pint green on the merged HEAD (feature/CERP-11); that result is the orchestrator's, not re-run here.

## Goal Achievement

### Observable Truths (ROADMAP success criteria)

| # | Truth | Status | Evidence |
|---|-------|--------|----------|
| 1 | A Knowledge search page in the Knowledge group returns matching articles, while the Filament global search in the panel header shows no knowledge results | VERIFIED | `app/Filament/Pages/KnowledgeSearchPage.php`: slug `knowledge-search`, `InKnowledgeGroup`, `$navigationSort = 40` (after the three resources), `search()` runs `KnowledgeSearch::forViewer()->search()`. `AdminPanelProvider` uses `globalSearchResourceOptIn()`; none of `KnowledgeArticleResource`, `IncidentResource`, `IncidentPageResource`, `RetrospectiveResource` declares `$isGloballySearchable` (grep: only Client, Project, Task opt in). Test `KnowledgeSearchPageTest` "keeps knowledge out of the header search while the page finds it". |
| 2 | Query without diacritics or in other case finds accented text, a word prefix finds the full word, a title match ranks above a body-only match | VERIFIED | Migration `2026_11_29_000100` creates `public.kokpit_cs` (simple + `unaccent` over the nine word token types) and the generated `search_vector` (title A, body B, row sections C) with GIN index. `KnowledgeSearch::addWord()` uses `to_tsquery('public.kokpit_cs', ?)` with prefix `:*`; `orderHits()` is lexicographic (incident number, then title tier via `:*A` / trigram on title, then `ts_rank_cd`, then `edited_at`, then id), so a body repeating the word 50 times cannot outrank a title hit. Tests in `KnowledgeSearchQueryTest`: zlutoucky / ZLUTOUCKY / Žluťoučký / prefix, decomposed spelling, konfig finds konfigurace, "lists the title match above an article that repeats the word 50 times only in its body". Readiness side: `SearchConfiguration` + `DeployVerifyCommand` check presence and folding of `kokpit_cs`. |
| 3 | Highlighted snippets, markup escaped never rendered, filter by kind, tag, folder, client and project | VERIFIED | `SearchSnippet` is the only file writing `<mark>` (grep of `app` and `resources`: one hit, `SearchSnippet.php:318`); every segment goes through `e()` before wrapping, control/sentinel characters are stripped, and `SearchHeadlines` neutralises `<` and `>` before `ts_headline` and computes it for the visible page ids only. Views contain no `{!!`; snippet echoed as an `HtmlString` with `{{ }}`. Tests: hostile-corpus case "renders the markup of a body as visible text with the mark as the only element, for every hostile case", forged-marker test, "writes the mark tag only in SearchSnippet", "prints nothing raw on the search page". Filters: `SearchFilters::fromInput()` validates and silently drops forged values; `KnowledgeSearch::applyFilters()` applies kind, every selected tag, folder subtree ids from `FolderTree`, client and project (a sub-page matches through its hub); five Selects on the page with URL state. Tests for each filter and for forged values in `KnowledgeSearchQueryTest`, `SearchFiltersTest`, `KnowledgeSearchPageTest`. |
| 4 | Search finds incident sub-pages (still out of lists) and text inside code blocks, paths and shell commands | VERIFIED | Sub-pages are normal `knowledge_articles` rows of kind `incident_page` and are returned by `search()`; `recent()` and filtered lists exclude them unless the kind filter asks (`restrictSubPages`), and a sub-page of an archived hub is dropped through the scoped `parent` relation. Hub row text (causes, timeline, actions taken, follow-ups) is kept in four capped columns by AFTER triggers on the four row tables (`2026_11_29_000200`), with backfill, so a word only in a row finds the hub. Paths, commands, flags: trigram leg always runs for words of 3 or more characters over six GIN trigram indexes via `AccentInsensitiveSearch::where()`. Tests: "finds the article whose text holds the typed fragment" with `/Users/example/`, `.env.example`, `nginx`, `--max-count`, `max-count`, `--max-count=5`; "returns the hub, and never a row, for a word that only one of its rows holds"; "stops finding the hub for a row that was deleted"; "typed % or _ is a plain character". |
| 5 | Results follow the viewer's visibility, proven with canary articles; the page is declared in the Partner permission matrix | VERIFIED | `KnowledgeSearch` only adds predicates to `KnowledgeArticle::query()` (scope never removed; a source-scan test reports `withoutGlobalScope`, `withTrashed`, table-by-name use). `SearchHeadlines::for()` clones the same scoped builder, so replayed ids of another account return nothing. Page has `#[AccessRule(Audience::AdminOnly)]` with `EnforcesPageAccessRule`. `tests/Support/PartnerMatrix.php:236` declares `KnowledgeSearchPage::class` admin true, partner false. `tests/Isolation/KnowledgeSearchVisibilityTest.php`: Admin finds every live canary, none of archived or archived-hub sub-pages; guest, Partner of either client, Partner without client and user without role get no row and no count from `search()` and `recent()`; headline replay returns nothing; 403 on page and Livewire component with no canary text; existing and nonexistent canary answered identically. `ChannelProbe::knowledgeSearchSegments` adds the page with every needle to the Partner Audit probe. |

**Score:** 5/5 roadmap success criteria verified (0 present, behavior-unverified). All plan-level must-have truths of 22-01 to 22-06 were read against the code; none failed.

### Plan-level truths and prohibitions (summary)

| Item | Status | Evidence |
|------|--------|----------|
| 22-01 menu order, URL `q`, pages of 20, count line, NFC and 200 code point cap, per-kind result links | VERIFIED | `KnowledgeSearchPage` (`#[Url] q`, `WithPagination`, `resultUrl()` match over four kinds), `KnowledgeSearch::PER_PAGE = 20`, `SearchQuery::MAX_LENGTH`; tests in `KnowledgeSearchPageTest` (links per kind, 45 articles into 20/20/5, Czech count forms). The 45-article overflow truth is tagged `backstop`; it is covered by a real paginated test, accepted. |
| 22-01 prohibition: no query, snippet or article text leaves the instance | VERIFIED | Grep of the page, `Queries/`, `SearchSnippet` and both migrations finds no `Http::`, curl or Guzzle use; all work is PostgreSQL. Judgment-tier, LLM-judge verdict only (non-authoritative): resolved, no flag. |
| 22-02 trigger sync without touching `edited_at`, `version_no`, activity | VERIFIED | Trigger function updates only the four search columns; triggers fire on text columns and `incident_id` (a follow-up status or task link does not match `UPDATE OF`); caps `left(..., 50000)` equal the CHECK literal; backfill loop present. Schema test `KnowledgeSearchSchemaTest` exists. |
| 22-02 short-query and no-words notices, `INC-NNNN` first | VERIFIED | `notice()` on the page, `orderHits()` incident tier; tests "explains a short query", "no-words notice", "puts the incident first for INC0042, inc42, Inc-42". |
| 22-03 sentinel safety, section badge, fragment windows, ellipses, row layout | VERIFIED | `SearchSnippet::fromHeadline/fromFragment/leading`, `SearchHeadlines`, row partial; tests in `KnowledgeSearchSnippetTest` and `KnowledgeSearchPageTest`. |
| 22-03 browser-level light/dark mark contrast (backstop) | NEEDS HUMAN | See human_verification item 1. |
| 22-04 URL state, forged values dropped, help and recent lists, empty states, reset, loading | VERIFIED | `SearchFilters::fromInput`, `mount()`, `search()`, `resetSearch()`, `getViewData()` states `initial`, `filtered`, `results`, `unusable`; tests listed in `KnowledgeSearchPageTest` (lines 406 to 749). |
| 22-04 failure behavior: danger toast, empty list area, usable page, content-free report | VERIFIED | `getViewData()` wraps the read in `DB::transaction`, reports `KnowledgeSearchFailed::from($e)` (class and SQLSTATE only, original not chained, so the typed text cannot reach a log line), sends the danger notification. Tests at `KnowledgeSearchQueryTest:477,489` and `KnowledgeSearchPageTest:749`. |
| 22-04 prohibition: query, matched text and snippets never in activity log, application log, error report | VERIFIED | No `Log::`, `activity()` or `logger()` in the page, query classes or `SearchSnippet` (grep); the failure class carries a fixed message. Judgment-tier, non-authoritative LLM-judge verdict: resolved, no flag. |
| 22-05 canary proof and Partner channel probe | VERIFIED (mutation proof not run) | Test file and probe segment exist and assert as described. The two planned mutation checks were not executed; see human_verification item 3. |
| 22-06 `kokpit:deploy:verify` sixth check, README, CONTRIBUTING | VERIFIED | `DeployVerifyCommand` lines 156 and 160 use `SearchConfiguration::isAvailable()` and `foldsCzech()`; README line 22 and CONTRIBUTING lines 130 and 300, 305 name `kokpit_cs` and the check. Documentation holds no instance-specific value (only the fictional `Žluťoučký KŮŇ` sample). |

### Required Artifacts

All artifacts declared in the six plans exist, are substantive (no stubs, no placeholder returns) and are wired:

| Artifact | Status | Details |
|----------|--------|---------|
| `database/migrations/2026_11_29_000100_add_knowledge_search_document.php` | VERIFIED | Guarded `kokpit_cs` creation, four section columns with kind and length CHECKs, generated `search_vector`, GIN index; symmetric `down()`. |
| `database/migrations/2026_11_29_000200_add_knowledge_search_row_text.php` | VERIFIED | Refresh and trigger functions, four triggers, backfill, six trigram indexes. |
| `app/Domain/Knowledge/Queries/{KnowledgeSearch,SearchQuery,SearchFilters,SearchHeadlines,SearchHit}.php` | VERIFIED | Used by the page; the query class never builds its own base. |
| `app/Domain/Knowledge/Support/{SearchSnippet,SearchConfiguration}.php` | VERIFIED | Snippet used by `SearchHeadlines` and `KnowledgeSearch::recent()`; configuration used by `DeployVerifyCommand`. |
| `app/Domain/Knowledge/Exceptions/KnowledgeSearchFailed.php` | VERIFIED | Used in the page's catch. |
| `app/Filament/Pages/KnowledgeSearchPage.php` | VERIFIED | Admin-only, last Knowledge item. |
| `resources/views/filament/pages/knowledge-search.blade.php`, `.../knowledge/search-result.blade.php`, `resources/css/kokpit-search.css` | VERIFIED | Stylesheet registered as Filament asset `kokpit-search` in `KnowledgeServiceProvider`. |
| `tests/Isolation/KnowledgeSearchVisibilityTest.php`, `tests/Support/ChannelProbe.php`, `tests/Support/PartnerMatrix.php` | VERIFIED | Present and contain the declared markers. |

### Key Link Verification

| From | To | Status | Details |
|------|----|--------|---------|
| Page `mount()` and `search()` | `SearchFilters::fromInput` | WIRED | Also in `filters()` on every request, so the Livewire payload is re-validated each render. |
| `KnowledgeSearch::applyFilters` | `FolderTree` subtree ids | WIRED | `$filters->folderIds` come from `SearchFilters`, never from the URL. |
| `KnowledgeSearch::search` | `SearchHeadlines::for($this->scoped, ids, $query)` | WIRED | Page ids only. |
| `SearchHeadlines` | `SearchSnippet::fromHeadline/fromFragment` | WIRED | |
| Page `getViewData` | `KnowledgeSearchFailed::from` | WIRED | |
| Row triggers | `kokpit_refresh_incident_search_text` | WIRED | |
| `DeployVerifyCommand` | `SearchConfiguration` | WIRED | |
| `ChannelProbe::uiSegments` | `knowledgeSearchSegments` | WIRED | `KnowledgeSearchPage::getUrl(['q' => needle])` and `Livewire::test()->assertForbidden()`. |

### Data-Flow Trace (Level 4)

| Artifact | Data variable | Source | Real data | Status |
|----------|---------------|--------|-----------|--------|
| Result rows | `$rows` / `SearchHit` | `knowledge_articles` via scoped Eloquent paginate; snippets from `ts_headline` on the page ids | Yes | FLOWING |
| Recent and filtered lists | `body_opening` | `left(body_md, 400)` on the scoped builder | Yes | FLOWING |
| Filter Selects | tag, folder, client, project options | `Tag::getWithType`, `FolderTree::load()`, `Client` and `Project` queries | Yes | FLOWING |

### Behavioral Spot-Checks

Step 7b: SKIPPED. The behaviors depend on PostgreSQL (`kokpit_cs`, triggers, `ts_headline`), which the verifier cannot reach; no named test was run here. Behavior-dependent truths (trigger sync, headline escaping, scope enforcement) are backed by the tests named above, which the orchestrator reports green on the merged HEAD. If that report is treated as insufficient, run `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/KnowledgeSearchQueryTest.php tests/Isolation/KnowledgeSearchVisibilityTest.php`.

### Probe Execution

Step 7c: SKIPPED. No probe-based verification is declared by this phase (no `scripts/*/tests/probe-*.sh` in the plans); the Partner channel probe is a Pest Audit test, reported green by the orchestrator.

### Requirements Coverage

| Requirement | Source plans | Description | Status | Evidence |
|-------------|--------------|-------------|--------|----------|
| SRCH-01 | 22-01, 22-05 | A dedicated knowledge search page exists, separate from the Filament global search | SATISFIED | Page at `knowledge-search`, no knowledge resource in the global search, matrix row. |
| SRCH-02 | 22-01, 22-02, 22-06 | Ignores diacritics and case, prefix matching, titles ranked above body text | SATISFIED | `kokpit_cs`, weighted vector, lexicographic ranking, deploy readiness check. |
| SRCH-03 | 22-03, 22-04, 22-05 | Snippets and filters (kind, tag, folder, client, project), respects the viewer's visibility | SATISFIED | `SearchSnippet`, `SearchFilters`, canary isolation test. |
| SRCH-04 | 22-02, 22-03 | Finds incident sub-pages and the content of code, paths and commands | SATISFIED | Sub-pages in the same table, trigram leg, row text triggers. |

All four IDs appear in the ROADMAP phase entry and in REQUIREMENTS.md (section "Search (SRCH)" and the traceability table, where they are still marked Pending; updating the checkboxes and traceability status is a tracking step for the orchestrator). No orphaned requirement: REQUIREMENTS.md maps no other ID to Phase 22.

### Anti-Patterns Found

Debt-marker scan (`TBD`, `FIXME`, `XXX`, `TODO`, `HACK`) over all 18 implementation, view, migration and test-support files of the phase: no match. No placeholder returns, empty handlers, `console.log` or hardcoded empty props found in the page or the views; `= []` initial states are overwritten per request.

| File | Line | Pattern | Severity | Impact |
|------|------|---------|----------|--------|
| (none) | | | | |

### Deviations noted (not gaps)

- UI-SPEC "keep the previous results on failure" is not implemented: on failure the list area is empty and a danger toast shows (PD-22-10, Pitfall 11, a deliberate decision recorded in the plan, because keeping results would need them in public Livewire state). The roadmap criteria do not require it; the 22-04 truth was written for the empty list area, and the code matches it.
- Two mutation checks of 22-05 not executed (see human_verification item 3).

### Human Verification Required

#### 1. Mark contrast and escaped markup in a real browser

**Test:** Search a fictional word that sits in a body that also contains raw HTML and a script tag as text, in light and in dark mode.
**Expected:** Tag and script text visible as characters, only the matched word highlighted, highlight contrast readable in both modes.
**Why human:** Visual; the tests prove markup safety but not legibility.

#### 2. Result row appearance

**Test:** View a populated list at the Filament breakpoints, light and dark, including a long unbroken path or command and a hub found through a row (badge Shoda v:).
**Expected:** Clamped title (2 lines) and snippet (3 lines), wrapping of long text, readable badges, dimmed loading state and empty states as in UI-SPEC.
**Why human:** Tests assert CSS class names and clamp rules, not the rendered look.

#### 3. Mutation checks of plan 22-05 (optional hardening)

**Test:** Remove the scope in `KnowledgeSearch::forViewer()`, run the visibility test; change the expected 403 in the channel probe's search segment to 200, run the Audit channel test; revert both.
**Expected:** Both make a test fail.
**Why human:** Needs DDEV and a database; confirms the canary tests can actually fail.

### Gaps Summary

No gaps. All five roadmap success criteria and all plan-level truths are implemented, substantive and wired, and the four requirements SRCH-01 to SRCH-04 are accounted for. The status is `human_needed` only because of the visual checks (row appearance and mark contrast in light and dark mode, a declared browser-level backstop) and the two unrun mutation checks; none of them blocks the phase goal in code.

---

_Verified: 2026-11-29_
_Verifier: Claude (gsd-verifier)_
