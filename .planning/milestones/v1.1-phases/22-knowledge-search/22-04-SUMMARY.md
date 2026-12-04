---
phase: 22-knowledge-search
plan: 04
subsystem: knowledge-search
tags: [filament, livewire, filters, postgres, pest]

requires:
  - phase: 22-knowledge-search
    provides: "plan 22-01 search page, SearchQuery, KnowledgeSearch; plan 22-03 SearchSnippet::leading(), SearchHit with snippet fields, the row partial and the row view model"
provides:
  - "SearchFilters: validated kind, knowledge tag, folder subtree, client and project filters; forged values dropped silently"
  - "KnowledgeSearch::search(SearchQuery, SearchFilters, int) and KnowledgeSearch::recent(SearchFilters, int)"
  - "KnowledgeSearchFailed: the content-free report of a failed search"
  - "page: five filter Selects in a second schema, URL state for every filter, states initial, filtered, results, unusable, empty and empty library, resetSearch(), loading feedback, failure handling"
affects: [22-05]

actuals:
  tokens: 24000
  tasks: 3
  commits: 3
commits: 3
plan_head_before: 68071292260a3256f738cbf4349fc66b3a319c39
plan_head_after: 1070c1f00053e863b5a37d2baa9d944dd8d213fd

tech-stack:
  added: []
  patterns:
    - "filters are a final readonly value object whose fromInput() never throws and gives no message (shape of ReportFilters)"
    - "the page validates the client-controlled URL properties again on every request and sanitises the Livewire draft before the Selects validate it"
    - "a second Filament schema (filtersForm, state path filterData) so the query box and the filters render in separate rows of one form element"
    - "the list is read in DB::transaction() inside a try, so a failing statement rolls back to its savepoint and the request survives"

key-files:
  created:
    - app/Domain/Knowledge/Queries/SearchFilters.php
    - app/Domain/Knowledge/Exceptions/KnowledgeSearchFailed.php
    - tests/Feature/Knowledge/SearchFiltersTest.php
  modified:
    - app/Domain/Knowledge/Queries/KnowledgeSearch.php
    - app/Filament/Pages/KnowledgeSearchPage.php
    - resources/views/filament/pages/knowledge-search.blade.php
    - tests/Feature/Knowledge/KnowledgeSearchQueryTest.php
    - tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php
    - tests/Feature/Knowledge/KnowledgeSearchPageTest.php
    - tests/Feature/Schema/KnowledgeSearchSchemaTest.php

key-decisions:
  - "The filters live in a second schema (filtersForm, statePath filterData) next to the query box schema (form, statePath data), so the submit button can sit beside the query input (UI-SPEC row 1) while the filter grid is row 2"
  - "A query of only punctuation is the state unusable: the notice and no list at all, even with filters, so the existing no-words behaviour is kept"
  - "The folder filter needs no kind predicate: the database check knowledge_articles_folder_check already keeps folder_id null for every kind but general"
  - "Columns of the incident hub inside a parent callback are qualified through the callback builder, because a self-relation runs under a table alias"

requirements-completed: [SRCH-03]

coverage:
  - id: D1
    description: "The page filters by kind (several), knowledge tag (several, every tag required), folder with its subfolders, client and project; the filters combine with AND and with the query"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchQueryTest.php (the kind filter; the tag, folder, client and project filters); tests/Feature/Knowledge/KnowledgeSearchPageTest.php (the kind filter; the filters)"
        status: unknown
    human_judgment: false
  - id: D2
    description: "A sub-page is matched by the client, project and tag filters through its hub; a folder filter never returns an incident, a sub-page or a retrospective"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchQueryTest.php (matches the client through the hub; the project through the hub; a tag of a hub; returns the articles of the folder and of its subfolders)"
        status: unknown
    human_judgment: false
  - id: D3
    description: "Every filter lives in the URL, takes effect on submit only, and choosing a client narrows the projects and clears a project of another client"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchPageTest.php (applies the tag, folder, client and project on submit; limits the projects to the chosen client; applies it on submit only)"
        status: unknown
    human_judgment: false
  - id: D4
    description: "A forged or stale filter value (not a UUID, unknown or non-knowledge tag, unknown folder, client or project, project of another client, array for one id) is dropped silently with no message"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/SearchFiltersTest.php; tests/Feature/Knowledge/KnowledgeSearchPageTest.php (drops forged values of the URL silently; drops a project of another client and a forged value of the payload)"
        status: unknown
    human_judgment: false
  - id: D5
    description: "Empty query and no filter shows the help (Jak hledat, five lines) and the recently changed knowledge without sub-pages; filters alone list by change date; rows show the escaped opening of the body without a highlight"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchQueryTest.php (the recent list of an empty query); tests/Feature/Knowledge/KnowledgeSearchPageTest.php (the states of the page)"
        status: unknown
    human_judgment: false
  - id: D6
    description: "The bare number 42 under exactly the kind Incident lists incident 42 first and has no number tier without the filter"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchQueryTest.php and KnowledgeSearchPageTest.php (lists incident 42 first for the bare number)"
        status: unknown
    human_judgment: false
  - id: D7
    description: "Empty state, empty library with the Nový článek link, reset, loading feedback and a failed search that reports only the class and the SQLSTATE and keeps the page usable"
    requirement: SRCH-03
    verification:
      - kind: integration
        ref: "tests/Feature/Knowledge/KnowledgeSearchPageTest.php (the states of the page; a failed search); tests/Feature/Knowledge/KnowledgeSearchQueryTest.php (the report of a failed search)"
        status: unknown
    human_judgment: false
  - id: D8
    description: "In a real browser the states, the empty states, the Zrušit hledání controls and the loading indicator match 22-UI-SPEC.md in light and dark mode"
    requirement: SRCH-03
    verification:
      - kind: manual_procedural
        ref: "open /admin/knowledge-search with an empty query, a filter only and a query that matches nothing, light and dark (22-04-PLAN Task 3 human-check)"
        status: unknown
    human_judgment: true

duration: not timed
completed: 2026-11-29
status: complete
---

# Phase 22 Plan 04: Filters, Lists of an Empty Query and Page States Summary

**The search page now has the five filters of D-14 on a server-validated value object, the help plus recent-knowledge lists of D-15, the empty, empty-library, reset and loading states of the UI contract, and a failure path whose report carries only the exception class and the SQLSTATE.**

## Performance

- **Duration:** not timed
- **Tasks:** 3 of 3
- **Files:** 3 created, 7 modified (one of them, `KnowledgeSearchSchemaTest.php`, outside the plan's list)
- **Verification state:** nothing database-backed ran. The project rules forbid migrations and test runs against the shared database inside a worktree, which has no `vendor` and no database. Checked statically: `php -l` on every touched PHP file, the plan greps, `scripts/check-sensitive.sh`, Pint with the main checkout's binary (all clean), lefthook (sensitive-content, gitleaks) on each commit, and `KnowledgeSearchFailed::from()` executed for real with PDOException and RuntimeException inputs. The post-merge DDEV run is the verdict.

## Accomplishments

- `SearchFilters` (final readonly, private constructor): `none()`, `fromInput()` (never throws, no message), `isEmpty()`, `listsSubPages()`, `toUrl()`, `MAX_TAGS = 20`. Kinds: a string or a list, `ArticleKind::tryFrom`, unique, in case order. Tags: UUID strings only, lower-cased, unique, the first 20, then one query keeps the ids of tags of type knowledge. Folder: a UUID that `FolderTree::load()->has()` knows; `folderIds` is its `subtreeIds()`. Client: UUID of an existing client, archived included. Project: UUID of an existing project, archived included, of the client when one is set, kept without a client.
- `KnowledgeSearch::search(SearchQuery, SearchFilters, int)` and a private `applyFilters()`: kinds `whereIn`; per tag one group "has the tag, or is a sub-page whose hub has it" (AND across tags); folder `whereIn` on the tree ids; client and project each "own column, or a sub-page whose hub has it" through the scoped `parent` relation. The PD-22-2 orphan-sub-page predicate moved into `restrictSubPages()`, shared with the new `recent()`.
- `KnowledgeSearch::recent()`: the filters, no sub-page unless the kind filter asks for it (PD-22-1), `left(body_md, 400)` as `body_opening`, `edited_at` desc then `id` desc, 20 per page, each hit with `SearchSnippet::leading()` (PD-22-7).
- `KnowledgeSearchFailed::from()`: message "The knowledge search failed: <class> (SQLSTATE <state>)", the state taken from `PDOException::$errorInfo` only when it is five characters of `[0-9A-Z]`, else `unknown`; no previous exception.
- The page: untyped `#[Url]` props `kind`, `tag`, `folder`, `client`, `project`; `mount()` and every render pass them through `SearchFilters::fromInput()`; `search()` first replaces the Livewire draft with `SearchFilters::fromInput($this->filterData)->toUrl()` (so a forged payload value never reaches the Selects' own validation and never produces a message), then validates both forms and writes the URL props. `filtersForm` holds a 1/2/3/5-column grid of the five Selects (Druh, Štítky, Složka, Klient, Projekt) with the labels, placeholders and the folder helper; only the client Select is `->live()`, and its `afterStateUpdated` clears a project of another client. `resetSearch()` clears `q`, the five props and both forms. `getViewData()` decides the state and reads the list in `DB::transaction()` inside a `try`; a Throwable becomes `report(KnowledgeSearchFailed::from(...))`, a danger notification and an empty list area.
- The view: the submit button with `wire:loading.attr="disabled"` and its own loading indicator, the reset link-button (only while a query or a filter is set), the help callout with its five lines, the two list headings, the count line, the no-match empty state with the `Zrušit hledání` button, the empty-library state with the `Nový článek` link, and the list card with `wire:loading.class="opacity-60"` and `wire:loading.attr="aria-busy"`.
- Tests: new `SearchFiltersTest` (kind, tag, folder, client, project and the URL shape), filter, recent-list and failure-report cases in `KnowledgeSearchQueryTest`, kind, filter, state, reset, loading and failure cases in `KnowledgeSearchPageTest`; the one search helper of each of the three files gained `?SearchFilters $filters = null`.

## Task Commits

1. **Task 1: tracer, kind filter end to end** - `15ea9dcd` feat(knowledge): filter the knowledge search by kind
2. **Task 2: tag, folder, client and project filters** - `be595fcd` feat(knowledge): filter the knowledge search by tag, folder, client and project
3. **Task 3: lists of an empty query, states, failure handling** - `1070c1f0` feat(knowledge): add help, recent list, empty states and failure handling to search

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 3 - Blocking] A fourth caller of the changed signature**
- **Found during:** Task 1
- **Issue:** `tests/Feature/Schema/KnowledgeSearchSchemaTest.php` calls `KnowledgeSearch::search(SearchQuery)` three times; the new required `SearchFilters` argument would break it.
- **Fix:** the three calls pass `SearchFilters::none()`.
- **Files modified:** `tests/Feature/Schema/KnowledgeSearchSchemaTest.php` (not in the plan's file list)
- **Commit:** `15ea9dcd`

**2. [Rule 1 - Bug] A test asserted the old behaviour of the page without a query**
- **Found during:** Task 3
- **Issue:** "renders the page without a query and shows no result list" expected no row; D-15 now lists the recent knowledge there.
- **Fix:** the test now expects the two recent articles, the search landmark and no count line.
- **Files modified:** `tests/Feature/Knowledge/KnowledgeSearchPageTest.php`
- **Commit:** `1070c1f0`

### Adjustments

**3. [Plan wording] Two schemas instead of one form**
- R-22-04-3 says "the form gets a grid of five Selects". UI-SPEC puts the submit button in row 1 beside the query input, the filter grid in row 2 and the reset in row 3, and one schema renders as one block, so the filters are a second schema (`filtersForm`, state path `filterData`) next to the query schema (`form`, state path `data`); both sit in one `<form wire:submit="search">`. Tests address the draft as `data.q` and `filterData.<key>`.

**4. [Plan wording] A punctuation-only query**
- The plan's three states do not cover a query that parses to nothing usable. It keeps its previous behaviour: state `unusable`, the no-words notice and no list, with or without filters.

**5. [Scope] The folder predicate has no kind clause**
- The plan's truth says a folder filter never returns an incident, sub-page or retrospective. `knowledge_articles_folder_check` already keeps `folder_id` null for every kind but general, so `whereIn(folder_id, ...)` is enough; a query test over `allKinds()` proves it.

**6. [Scope] No feature test run**
- See "Verification state". Nothing was migrated.

### TDD note (Tasks 2 and 3 carry `tdd="true"`)

Tests and implementation were written together and committed together; the database-backed tests could not be run before implementation in a worktree, so no separate RED commit exists.

## Issues Encountered

Points to watch in the post-merge run, all behaviours of Filament, Livewire or PostgreSQL that could not be executed here:

- The tests read the filter Selects through `$component->instance()->filtersForm->getFlatComponents()` and `Select::getOptions()`, and trigger `afterStateUpdated` through `->set('filterData.client', ...)` (Filament's `updatedInteractsWithSchemas`). If a Filament version does not run the hook on a test `set()`, switch those two cases to `fillForm`-style helpers.
- A self-relation (`whereHas('parent')` on the same table) runs the subquery under a table alias; the client, project and tag-of-hub predicates qualify their columns through the callback builder (`$hub->qualifyColumn()`), and the nested `whereHas('tags')` inside it relies on the aliased model table being used for the taggables join. If PostgreSQL reports an ambiguous or unknown `knowledge_articles` column there, that is the place.
- The failure test renames `public.kokpit_cs`; it expects the first search statement to fail with a 5-character SQLSTATE and the savepoint rollback to leave the connection usable. `Exceptions::fake()` is used, so nothing is written to a log file.
- `x-filament::button` is rendered with `:loading-indicator="false"` and an explicit `x-filament::loading-indicator`, and `wire:loading.attr="disabled"` is expected to win over the component's own `aria-disabled` default (attribute merge, caller first). The tests only look for the attribute strings in the HTML.
- The Select placeholder text is checked through `Select::getPlaceholder()`, not in the HTML, because a non-native Select serialises it into an Alpine config.

## Known Stubs

None.

## Threat Flags

None beyond the plan's register. T-22-13 (every filter validated for shape, existence and project-belongs-to-client, folder ids from the tree, silent drop, tests per key), T-22-14 (the report carries class and SQLSTATE only, no previous exception, canary test) and T-22-15 (`MAX_TAGS`, bounded folder tree) are covered as planned. UI-SPEC's "the list area keeps the previous results" on failure is not emulated (PD-22-10, RESEARCH Pitfall 11) and stays flagged to the owner.

## Self-Check

- Files exist: all 3 created and 7 modified files are in the worktree and committed.
- Commits exist: `15ea9dcd`, `be595fcd`, `1070c1f0` are ancestors of HEAD.
- Acceptance greps hold: `public static function fromInput`, `ArticleKind::tryFrom`, `public mixed $kind`, `SearchFilters::none()` in the query test, `MAX_TAGS`, `Str::isUuid`, `subtreeIds`, `TagType::Knowledge`, `folderIds` in `KnowledgeSearch`, `knowledge.search.folder_helper`, `->live()`, `public function recent`, `public function resetSearch`, `DB::transaction`, `knowledge.search.help.heading`, `aria-busy`, `SQLSTATE`, `KnowledgeSearchFailed::from`, `x-filament::empty-state`.
- Not verified (post-merge): the Pest runs of the plan, PHPStan, the human check of the states in light and dark mode.

## Self-Check: PASSED (static checks and the pure exception behaviour only; database-backed checks pending the merge)
