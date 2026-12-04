---
phase: 22-knowledge-search
reviewed: 2026-12-01T00:00:00Z
depth: standard
files_reviewed: 36
files_reviewed_list:
  - app/Domain/Knowledge/Exceptions/KnowledgeSearchFailed.php
  - app/Domain/Knowledge/Models/KnowledgeArticle.php
  - app/Domain/Knowledge/Queries/KnowledgeSearch.php
  - app/Domain/Knowledge/Queries/SearchFilters.php
  - app/Domain/Knowledge/Queries/SearchHeadlines.php
  - app/Domain/Knowledge/Queries/SearchHit.php
  - app/Domain/Knowledge/Queries/SearchQuery.php
  - app/Domain/Knowledge/Support/SearchSnippet.php
  - app/Domain/Knowledge/Support/SearchConfiguration.php
  - app/Console/Commands/DeployVerifyCommand.php
  - app/Filament/Pages/KnowledgeSearchPage.php
  - app/Providers/KnowledgeServiceProvider.php
  - database/migrations/2026_11_29_000100_add_knowledge_search_document.php
  - database/migrations/2026_11_29_000200_add_knowledge_search_row_text.php
  - lang/cs/knowledge.php
  - lang/cs/kokpit.php
  - resources/css/kokpit-search.css
  - resources/views/filament/knowledge/search-result.blade.php
  - resources/views/filament/pages/knowledge-search.blade.php
  - tests/Feature/Knowledge/KnowledgeArticleResourceTest.php
  - tests/Feature/Knowledge/KnowledgeNavigationTest.php
  - tests/Feature/Knowledge/KnowledgeSearchPageTest.php
  - tests/Feature/Knowledge/KnowledgeSearchQueryTest.php
  - tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php
  - tests/Feature/Knowledge/SearchFiltersTest.php
  - tests/Feature/Schema/KnowledgeSearchSchemaTest.php
  - tests/Feature/Search/AccentInsensitiveSearchTest.php
  - tests/Feature/Operations/DeployVerifyCommandTest.php
  - tests/Isolation/KnowledgeSearchVisibilityTest.php
  - tests/Support/ChannelProbe.php
  - tests/Support/KnowledgeSearchCorpus.php
  - tests/Support/PartnerMatrix.php
  - tests/Unit/Knowledge/SearchQueryTest.php
  - tests/Unit/Knowledge/SearchSnippetTest.php
  - README.md
  - CONTRIBUTING.md
findings:
  critical: 0
  warning: 5
  info: 8
  total: 13
  necessity: 2
status: issues_found
---

# Phase 22: Code Review Report

**Reviewed:** 2026-12-01
**Depth:** standard
**Files Reviewed:** 36
**Status:** issues_found

## Summary

The knowledge search is carefully built. I traced the query path (SearchQuery, KnowledgeSearch, SearchHeadlines, SearchSnippet) for injection and for visibility leaks and found none:

- Every value that reaches SQL is bound.
- The tsquery text is built only from letter, digit and mark runs.
- The LIKE patterns escape `%`, `_` and `!`.
- The snippet is escaped segment by segment before the only `<mark>` is written.
- The search only adds predicates to the scoped builder and never widens it.

The defects are in the details around that core:

- A real display bug: the snippet "cut" flags are wrong whenever the text has `<` or `>` in it.
- A migration that trusts a pre-existing text search configuration without checking it.
- Error handling in the page and in `KnowledgeSearchFailed` that either leaves queries unguarded or hides where a programming error came from.
- Small items: stale docs and labels, a necessity item, and a few UI details.

No test-reliability problems were found in the listed test files. I did not run the suite, as instructed.

## Warnings

### WR-01: Spurious leading or trailing ellipsis whenever the source text contains `<` or `>`

**File:** `app/Domain/Knowledge/Queries/SearchHeadlines.php:206-245`
**Issue:** `headlineRows()` takes `head{n}` and `tail{n}` from the `$source` expression. In `$source`, `<` and `>` are already translated to the control characters `chr(4)` and `chr(5)` (line 136). `entry()` compares them with `SearchSnippet::plain($headline)`, which restores `\x04` and `\x05` to `<` and `>`. `cutAtStart()` and `cutAtEnd()` then compare byte for byte, so a `<` in the plain text never equals the `\x04` in the head or tail. Any article whose opening or closing text (the first or last words, within the headline length) holds an angle bracket therefore reports `cutStart` or `cutEnd` as true. Such text is common in this knowledge base: markdown blockquotes (`>`), shell redirects, `->`, `=>`, inline HTML, generics. The result row prints a false "…" where the snippet really is at the start or end of the text. The existing test for markup (`KnowledgeSearchQueryTest.php:455`) covers `recent()`, which does not use this path, so nothing catches it.
**Fix:** Restore the markers on the head and tail before comparing, in `entry()`:
```php
$head = $row->getAttribute('head'.$index);
$tail = $row->getAttribute('tail'.$index);
...
'cutStart' => is_string($head) && self::cutAtStart($plain, SearchSnippet::plain($head)),
'cutEnd' => is_string($tail) && self::cutAtEnd($plain, SearchSnippet::plain($tail)),
```
Add a search test whose body starts with `> quoted` or `<b>` and ends with `->`, and assert `cutStart` and `cutEnd` are false.

### WR-02: Migration trusts any existing `public.kokpit_cs` and freezes its output into the generated column

**File:** `database/migrations/2026_11_29_000100_add_knowledge_search_document.php:48-62, 86-94`
**Issue:** The configuration is created only when `pg_ts_config` has no `kokpit_cs`. An existing one is accepted by name alone, so a database owner may create it first, as the README and CONTRIBUTING describe. The migration then adds the `search_vector` GENERATED ... STORED column and fills it using that configuration. If the pre-created configuration maps words without `unaccent` (a typo, or a missing `ALTER MAPPING`), every stored vector is built without folding. The file's own header says the column is frozen to the configuration. `kokpit:deploy:verify` does detect the problem, but only after the migration has run and been recorded, so fixing the mapping afterwards still needs a rewrite migration that nobody planned for. The failure is also silent at migration time.
**Fix:** After the guarded block, assert the folding inside the migration and abort before the column is added:
```php
DB::unprepared(<<<'SQL'
    DO $$
    BEGIN
        IF to_tsvector('public.kokpit_cs'::regconfig, 'Žluťoučký KŮŇ')::text <> '''kun'':2 ''zlutoucky'':1' THEN
            RAISE EXCEPTION 'public.kokpit_cs does not fold Czech diacritics through unaccent';
        END IF;
    END $$
    SQL);
```
This reuses the sample of `SearchConfiguration`, so the constants stay in step with a schema test.

### WR-03: Part of the page's database work runs outside the guarded block

**File:** `app/Filament/Pages/KnowledgeSearchPage.php:415-453`
**Issue:** PD-22-10 says a failed search is reported through `KnowledgeSearchFailed`, answered with a danger notification and an empty list area. Only the `DB::transaction(...)` around `search()` and `recent()` is inside the `try`. `$this->filters()` (line 415) does the tag, client, project and folder-tree reads, and `$this->rows($results)` (line 453) does the client, project and folder reads. Both run on every render outside it. A database error there is not turned into the fixed-message exception, is not shown as the notification, and surfaces as an HTTP 500 through Livewire. The two methods also run on every Livewire update, including the live client select. The behaviour of the page therefore depends on which query fails.
**Fix:** Move `filters()` and `rows()` inside the `try` and build the view data from the result. Or catch `QueryException` around the whole body of `getViewData()` and return the `failed` shape.

### WR-04: `KnowledgeSearchFailed` hides the origin of programming errors

**File:** `app/Domain/Knowledge/Exceptions/KnowledgeSearchFailed.php:23-31` (caught at `app/Filament/Pages/KnowledgeSearchPage.php:435`)
**Issue:** The page catches every `Throwable` and reports a new exception that carries only `get_debug_type()` and an SQLSTATE. For a PDO or query failure this is the right trade-off, because the bindings hold the typed text. For anything else, such as a `TypeError` or `ValueError` in `SearchSnippet`, `SearchHeadlines` or `KnowledgeSearch`, the log reads `The knowledge search failed: TypeError (SQLSTATE unknown)`. The trace of the new exception points at the `catch` line, not at the defect, and there is no file or line. A real bug in the search code becomes undiagnosable from the log. The user-facing text only says "try again".
**Fix:** The leak concern applies to the message of the original and to its bindings, not to its file and line. Add them to the fixed message for every non-PDO failure:
```php
$where = $failure instanceof PDOException ? '' : ' at '.basename($failure->getFile()).':'.$failure->getLine();
return new self('The knowledge search failed: '.get_debug_type($failure).$where.' (SQLSTATE '.$state.')');
```
Alternatively, catch only `QueryException` and let other errors propagate with their trace.

### WR-05: Impossible-state guard: retrospective folder lookup in result rows

**File:** `app/Filament/Pages/KnowledgeSearchPage.php:492-499, 522`
**Category:** necessity
**Issue:** `rows()` treats a retrospective as a possible holder of a folder. `$needsFolders` is set for `ArticleKind::Retrospective` with a non-null `folder_id`, and `folderPath` is resolved for any non-null `folder_id`. The state cannot occur. `knowledge_articles_folder_check` is `CHECK (folder_id IS NULL OR kind = 'general')` (`database/migrations/2026_11_25_000100_create_knowledge_articles_table.php:87`), and no later migration relaxes it. The class docblock of `KnowledgeSearch::applyFilters` says the same ("a folder holds general articles only"). The extra branch makes the view's `location === 'folder'` case claim retrospectives have folder paths.
**Fix:** Test for `ArticleKind::General` only, or drop the kind test and rely on `folder_id !== null`. Keep a one-line comment that the constraint guarantees it.

## Info

### IN-01: Stale and misleading documentation

**File:** `app/Domain/Knowledge/Queries/SearchQuery.php:23-25`; `app/Console/Commands/DeployVerifyCommand.php:42`
**Issue:** The `SearchQuery` docblock says longer punctuation-only words "stay for the substring leg of a later plan of this phase". That leg exists now (`KnowledgeSearch::addWord`). `DeployVerifyCommand::$description` still lists only the database, Redis, migrations, collation and GD, although a sixth check, the search configuration, was added and is named in the class docblock.
**Fix:** Say "stay for the substring leg" in the first, and add "and that the knowledge full-text configuration folds Czech" to the second. Add a test that pins `$description`, or accept the drift.

### IN-02: Czech label grammar: "Hledat v znalostech"

**File:** `lang/cs/knowledge.php:700`
**Issue:** The preposition before a word starting with "zn" is "ve", so the submit button should read "Hledat ve znalostech". Page titles and the empty-state texts are correct.
**Fix:** Change the value to `'Hledat ve znalostech'`, and check that no test asserts the old text.

### IN-03: `wire:loading.attr="aria-busy"` sets an empty value

**File:** `resources/views/filament/pages/knowledge-search.blade.php:70`
**Issue:** Livewire's `wire:loading.attr` writes the attribute with an empty value (`aria-busy=""`). ARIA treats that as not busy, so the intended "busy" hint never reaches a screen reader.
**Fix:** Drop it, or set the state explicitly with Alpine (`x-bind:aria-busy` tied to `$wire.$loading`), or keep only the visual `wire:loading.class`.

### IN-04: Inline styles and a stylesheet that disagree, and a "no literal colour" claim that is not true

**File:** `resources/css/kokpit-search.css:6-9, 108, 118, 134-135`; `resources/views/filament/pages/knowledge-search.blade.php:77-94`
**Issue:** The header of the stylesheet says "No literal colour". The file uses `white` twice (`.dark .kokpit-search-title`, and `color-mix(in srgb, white 5%, ...)`). The list, count and heading styles, and the icon sizes, exist twice: once as `.kokpit-search-list`, `.kokpit-search-count` and `.kokpit-search-icon` in the CSS file, and again as `style="..."` attributes in the two Blade files. Whichever is changed later will quietly lose to the other. `.kokpit-search-heading` is used in the view and has no rule.
**Fix:** Keep one source. Either move the inline styles into the stylesheet, or drop the duplicate rules. Correct the header comment, or use `var(--color-white, #fff)`-style tokens.

### IN-05: A page number past the last page shows an empty list under a non-zero count

**File:** `app/Domain/Knowledge/Queries/KnowledgeSearch.php:114, 146, 174, 187`; `resources/views/filament/pages/knowledge-search.blade.php:75-104`
**Issue:** The page is clamped to `MAX_PAGE`, not to the last page. A stale `?page=5` after the result set shrinks (an article archived in another tab) gives a paginator with `total() > 0` and no items. The view prints the heading or the count and an empty `<ul>`, with the pagination bar, not the empty state.
**Fix:** In `getViewData()`, when `$results->total() > 0 && $results->items() === []`, call `$this->setPage($results->lastPage())` and read again. Or clamp the page to `ceil(total / PER_PAGE)` in the query class.

### IN-06: Words are capped before empty ones are discarded

**File:** `app/Domain/Knowledge/Queries/SearchQuery.php:73-83`
**Issue:** `array_slice(explode(' ', $text), 0, MAX_WORDS)` runs before the loop drops tokenless words shorter than 3 characters (`-`, `&`, `/`). A pasted line such as `a - b - c - d - e - f` uses its 10 slots on separators and silently searches fewer real words than the cap allows. The behaviour is deterministic and safe, but it goes against the documented "10 words".
**Fix:** Filter first, then slice: build `$words` from all `explode` parts and `array_slice($words, 0, self::MAX_WORDS)` afterwards.

### IN-07: Necessity: boolean parsing that cannot be needed

**File:** `app/Domain/Knowledge/Queries/SearchHeadlines.php:315-318`
**Category:** necessity
**Issue:** `isTrue()` accepts `true`, `'t'`, `'true'`, `1` and `'1'` for a column that is the boolean result of a SQL `like`. The application connects through `pdo_pgsql` on PHP 8.5, which returns a PHP `bool` for PostgreSQL booleans, and the tests run on the same driver. This rests on judgment, because the repository contains no fixed driver option that proves it, so it is Info.
**Fix:** Use `$value === true`. Keep the wider set only if a deployment with emulated prepares is a real target, and then say so in a comment.

### IN-08: The refresh trigger can lose a concurrent writer's row for writers that do not lock the hub

**File:** `database/migrations/2026_11_29_000200_add_knowledge_search_row_text.php:23-27, 74-93`
**Issue:** The header says every writer is covered, and that the row Actions already hold the hub row lock. Under READ COMMITTED, two transactions that insert rows for the same hub without taking that lock can still leave one row out of the section text:
1. Both transactions aggregate with their own snapshot.
2. The second `UPDATE` waits on the first and is re-checked after the commit.
3. Its `SET` subselects keep the old snapshot, so they do not see the first writer's row.

The text is repaired by the next change of any row of that incident, as the header says for the trigger-disabled case, but the race itself is not documented. A single administrator makes it unlikely.
**Fix:** Add the case to the "Limits" paragraph. Or take the lock inside `kokpit_refresh_incident_search_text` with `PERFORM 1 FROM knowledge_articles WHERE id = hub FOR UPDATE;` before the aggregation, which makes the rule hold for raw SQL and console writers too.

---

_Reviewed: 2026-12-01_
_Reviewer: Claude (gsd-code-reviewer)_
_Depth: standard_
