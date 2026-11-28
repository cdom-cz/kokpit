# Phase 22: Knowledge Search - Research

**Researched:** 2026-11-28
**Domain:** PostgreSQL 18 full-text search (`tsvector` + `pg_trgm`) behind a Filament 5 / Livewire 4 page, with safe snippets and fail-closed visibility
**Confidence:** HIGH for the database design and the snippet pipeline (every SQL claim below was executed on the DDEV PostgreSQL 18.6 in a scratch database that was dropped afterwards); MEDIUM for the managed-PostgreSQL rights on the Zerops target (proven only for a non-superuser database owner, not on Zerops itself).

<user_constraints>
## User Constraints (from CONTEXT.md)

### Locked Decisions

**What is searched (SRCH-01, SRCH-04)**
- **D-01:** The structured rows of an incident (causes, timeline entries, actions taken, follow-ups) are searchable. A match inside one of them returns the incident hub as the result, and the snippet shows which section matched. The hub's search document is therefore built from the title, the Markdown body and the text of these rows.
- **D-02:** Archived articles are never searched and there is no switch to include them. They are found only by restoring them from the list. This holds for every kind, including archived retrospectives.
- **D-03:** An incident is found by its number even when the number is not in its text. A query of the form `INC-NNNN` gives an exact number match that ranks above every text match. The bare number `42` is recognised as an incident number only when the kind filter is set to incidents.
- **D-04:** Incident sub-pages are searchable although they stay out of every list; hiding them from listings must never be applied inside the search query. Retrospectives are searchable as a normal kind. The retrospective time overview is a snapshot outside the Markdown body and is never searched.

**Matching and ranking (SRCH-02, SRCH-04)**
- **D-05:** Several words in a query are joined with AND, and each word matches as a prefix. A further word narrows the result. The tsquery is built in PHP from folded tokens, never from raw input.
- **D-06:** A trigram leg runs always, as a union with the full-text leg, not only when the full-text leg returns few rows. It is what finds fragments of paths, commands and flags (`nginx` in `/etc/nginx/nginx.conf`, a flag in a shell command), because the default parser keeps a path as one token.
- **D-07:** A query shorter than three characters uses prefix full-text only, and the page shows a notice that paths and commands are searched from three characters on. There is no minimum length.
- **D-08:** Ranking: title weight A above body weight B (`ts_rank_cd`), the exact `INC-NNNN` match above everything, and the date of last change (newest first) breaks ties.

**Result presentation (SRCH-03)**
- **D-09:** A result row shows a kind badge, the folder path (for an incident its number and status), the client and the project (a sub-page shows the client and project of its incident hub), the title and one snippet. Tags and the change date are not shown on the row.
- **D-10:** One snippet of about 200 characters per result, produced by `ts_headline` only for the visible page of results. Any markup of the article body appears escaped; the highlight is added after escaping (sentinel characters, then `<mark>`).
- **D-11:** Results are paged in classic pages of 20, the same way as the other lists in the panel.
- **D-12:** A result for an incident sub-page opens the sub-page view directly (D-11 of Phase 21) and shows the breadcrumb "incident number, then sub-page type". A result for a hub, an article or a retrospective opens its own view screen.

**Page and filters (SRCH-01, SRCH-03)**
- **D-13:** The search runs on submit (Enter), not while typing. The query and every filter live in the query string, so a result can be reloaded and shared between tabs.
- **D-14:** Filters: kind (multi-select), tag (multi-select, knowledge tags only), folder (a selected folder includes all its subfolders), client and project (single select). Filters combine with AND.
- **D-15:** With an empty query the page shows a short help (no diacritics needed, prefix match, paths and commands from three characters) and below it the most recently changed knowledge. Filters without a query list the matching knowledge by change date.
- **D-16:** The page is the last item of the Knowledge menu group, after General knowledge, Incidents and Retrospectives. No other list gets its own search box in this phase, and knowledge resources do not opt in to the Filament global search.

**Visibility (SRCH-03)**
- **D-17:** The search query only adds predicates to an already scoped builder. It shares one scope with the listings (the same Partner scope class and Policies), so the two cannot diverge. The page is declared in the Partner permission matrix and the Partner route rules in the same pull request, and canary articles prove that no account gets a result, title or snippet of an article it cannot open.

### Claude's Discretion
- Exact PostgreSQL objects: the `kokpit_cs` text-search configuration (`simple` plus `unaccent`), the generated `search_vector` column and its GIN index, the trigram indexes on top of `kokpit_search_text()`, and how the text of incident rows reaches the hub's search document (generated column cannot read other tables, so a trigger or a maintained column is the planner's and researcher's choice).
- The similarity threshold of the trigram leg and how the two legs are merged and ranked together.
- Czech wording, icons, the exact empty-state copy and the notice for short queries, the layout of filters on the page, and the cap on body length that goes into the vector.
- The Livewire page structure and how snippets are rendered safely in Blade.

### Deferred Ideas (OUT OF SCOPE)
- Including archived articles through a switch (decided against for v1.1; revisit if restoring from the list proves awkward).
- Search boxes inside the individual lists that hand the query to the search page (more Partner-matrix surface for little gain now).
- Live search while typing with debounce.
- Semantic search, Czech stemming, typo tolerance (SRCH-05, future requirements).
- Reviewed todo not folded: "Redesign unreadable time report layout" (keyword match only, unrelated).
</user_constraints>

<phase_requirements>
## Phase Requirements

| ID | Description | Research Support |
|----|-------------|------------------|
| SRCH-01 | A dedicated knowledge search page exists, separate from the Filament global search | New Filament `Page` in `app/Filament/Pages` with `#[AccessRule(Audience::AdminOnly)]` + `EnforcesPageAccessRule` (pattern of `TimeReportPage`), `navigationSort = 40` after the three existing sorts 10/20/30; global search stays off because no knowledge resource declares `$isGloballySearchable` (already pinned by `tests/Arch/KnowledgeSeamTest.php:754`). |
| SRCH-02 | Search ignores diacritics and case, supports prefix matching and ranks titles above body text | `kokpit_cs` configuration (`unaccent, simple`), generated `search_vector` (title A, body B, rows C), prefix `tsquery` built in PHP, lexicographic rank tiers (number, title hit, `ts_rank_cd`, `edited_at`). Executed proof below: `zlutoucky:*` finds `Příliš žluťoučký kůň`; `ts_rank_cd` alone does NOT guarantee title above body (a body-heavy row scored 56.8 against 1.0 for the title hit). |
| SRCH-03 | Results show snippets and filters (kind, tag, folder, client, project) and respect the viewer's visibility | Two-phase read (ids and rank first, headlines only for the 20 visible ids), `ts_headline` with control-character sentinels and `<`/`>` neutralised, escape-then-`<mark>` in PHP, `KnowledgeSearch` takes a scoped `KnowledgeArticle::query()` builder, filters validated server-side like `ReportFilters`. |
| SRCH-04 | Search also finds incident sub-pages and the content of code, paths and commands | No `parent_id`/kind hiding inside the query; always-on trigram leg (`kokpit_search_text(col) LIKE`) via the existing `AccentInsensitiveSearch::where()`; four maintained row-text columns on the hub kept in sync by database triggers. |
</phase_requirements>

## Project Constraints (from CLAUDE.md)

Directives from `.claude/CLAUDE.md` that bind this phase (same authority as locked decisions):

- **Fictional data only.** No client names, prices, real e-mails, company IDs other than `12345678`, hostnames, tokens or personal absolute paths in code, tests, fixtures, docs, `.planning/` or commit messages. Use `example.com`, `/Users/example/`, runtime-assembled fakes. Run `scripts/check-sensitive.sh` before every commit; never bypass the lefthook hook (`--no-verify`, `LEFTHOOK=0`).
- **Worktrees, tests and migrations.** Write code and tests in worktrees; run only cheap checks there. **Do not run migrations from a worktree.** After the merge into the HEAD branch: run the migrations there, then the full suite in DDEV the way CI does: `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency`. Do not use `pest --parallel`.
- **Tests run in DDEV** (`ddev exec`; the host has no DB). Test DB name must end in `_test` (`kokpit_test`).
- **Data integrity.** UUID v7 keys, plus foreign keys, unique and partial indexes and check constraints enforced in the database. This phase adds no table; it adds columns, triggers, a text-search configuration and indexes.
- **Security.** Partner must never see another client's data; enforced by Policies and global query scopes, not UI hiding. Every new screen, route and Livewire component is declared in `PartnerMatrix` (and `RouteRules` where the route audit needs it) in the same pull request.
- **GSD workflow.** File edits go through a GSD command; `.planning/` content in English; all Czech UI text in `lang/cs`.

## Summary

The database design is settled and proven on the real engine. A custom `public.kokpit_cs` text-search configuration (`COPY = pg_catalog.simple`, word-type tokens mapped to `public.unaccent, pg_catalog.simple`) gives accent- and case-insensitive whole-word and prefix matching; it can be created by a non-superuser database owner exactly like the existing `kokpit_search_text()` wrapper, so the "rights on managed PostgreSQL" flag has the same risk profile as Phase 1's migration. `to_tsvector('public.kokpit_cs'::regconfig, ...)` is accepted in a `GENERATED ALWAYS AS (...) STORED` column on PG 18.6, so `title` (weight A), `body_md` (B) and the maintained incident-row text (C) form one self-consistent `search_vector` with one GIN index. The real column is **`body_md`** (STACK.md says `body_markdown`; that is stale).

Three facts from the experiments drive the design. (1) The default parser keeps `/etc/nginx/nginx.conf` and `/Users/example/projects/app` as single `file` tokens, so `ts_headline` cannot highlight `nginx` inside a path; the always-on trigram leg finds the row and the snippet needs a small PHP fallback to locate and highlight the fragment. (2) `ts_headline` with default options silently deletes HTML-looking tags from the excerpt and the PostgreSQL manual states the output is not safe for web pages; neutralising `<`/`>` before the call (translate to control characters) keeps the markup as visible literal text, which is what UI-SPEC demands, and the escape-then-`<mark>` step in PHP is then the only place where markup is created. (3) `unaccent` changes string length for common Czech typography (`„` becomes `,,`), so a character offset found in the folded text cannot be applied to the original text.

Ranking must be lexicographic, not a single score: `ts_rank_cd` with the default weights let a body-heavy row (56.8) beat a title hit (1.0). Sort by `exact incident number DESC, title hit DESC, ts_rank_cd DESC, edited_at DESC, id`. The hub's search document needs four maintained text columns (one per section, so the page can name the matching section) kept in sync by `AFTER` triggers on the four row tables, because a generated column cannot read other tables and database triggers cover every writer, as the project does elsewhere. Each section column must be capped (50 000 characters recommended): five sections of 100 000 unique-word characters produced a 1 000 426-byte vector, one step from PostgreSQL's 1 MiB hard limit, which would make the row write itself fail.

**Primary recommendation:** One migration adds `kokpit_cs`, the four trigger-maintained section columns, the generated `search_vector` + GIN index and the trigram indexes; one `KnowledgeSearch` query class (Eloquent builder only, no `DB::table`) does a two-phase read; one `SearchSnippet` class turns a `ts_headline` string or a PHP fragment into an escaped, `<mark>`-only HtmlString; one admin-only Filament page renders it. Update the three existing tests that this migration breaks (listed under Pitfall 7).

## Architectural Responsibility Map

| Capability | Primary Tier | Secondary Tier | Rationale |
|------------|-------------|----------------|-----------|
| Accent/case folding, prefix and substring matching, ranking | Database / Storage | API / Backend (builds the tsquery) | `kokpit_cs`, `search_vector`, GIN and trigram indexes live in PostgreSQL; PHP only tokenises the typed text. |
| Keeping the hub's search document in sync with incident rows | Database / Storage | API / Backend (Actions unchanged) | Triggers cover every writer (Actions, fixtures, console); a PHP-maintained column would be skipped by factories and raw SQL. |
| Visibility (archived, Partner scope, sub-page of archived hub) | API / Backend | Database (constraints) | `KnowledgeArticle` global scopes (`PartnerScope`, `SoftDeletes`) applied by building on `KnowledgeArticle::query()`; the query class only adds predicates (D-17). |
| Query parsing, INC-NNNN detection, filter validation | API / Backend | — | Client-controlled URL/Livewire input is validated in PHP (pattern of `ReportFilters`). |
| Snippet generation | Database (`ts_headline`) | API / Backend (escape, `<mark>`, trigram fallback) | D-10 locks `ts_headline`; the safety step must be PHP, after escaping. |
| Search page, filters, URL state, pagination | Frontend Server (Filament page + Livewire) | Browser (form submit only) | `#[Url]` props, `WithPagination`, Blade rendering of the escaped snippet. |
| Partner exclusion | API / Backend | — | Page `#[AccessRule(AdminOnly)]` plus the fail-closed model scope; declared in `PartnerMatrix`. |

## Standard Stack

No new Composer or npm package. Everything below is already in the repository or in PostgreSQL itself.

### Core
| Library / feature | Version | Purpose | Why standard |
|---------|---------|---------|--------------|
| PostgreSQL | 18.6 (DDEV `postgres:18`) [VERIFIED: `ddev exec -s db psql`, `select version()`] | Full-text search, trigram, generated columns, triggers | Brief demands own PostgreSQL search; no external engine. |
| `pg_trgm` | 1.6 [VERIFIED: `pg_extension` row in the DDEV `db` database] | GIN `gin_trgm_ops` for `LIKE '%x%'` | Already installed by `database/migrations/2026_10_30_000100_add_accent_insensitive_search.php`. |
| `unaccent` | 1.1 [VERIFIED: same query] | Diacritics folding inside `kokpit_cs` and in `kokpit_search_text()` | Already installed; trusted extension. |
| `kokpit_search_text(text)` | existing | `lower(public.unaccent('public.unaccent'::regdictionary, $1))`, IMMUTABLE | Base of every trigram index and of `AccentInsensitiveSearch`. |
| `App\Domain\Shared\Database\AccentInsensitiveSearch` | existing | Builds `kokpit_search_text(col) like kokpit_search_text(?) escape '!'` with `%`, `_`, `!` escaped | Reuse for the trigram leg: one mechanism, `ilike` is forbidden by a test. |
| Filament | 5.12.0 [VERIFIED: composer.lock] | Page, Select, Section, Callout, Badge, EmptyState, Pagination components | UI-SPEC components exist in `vendor/filament/support/resources/views/components` (callout, empty-state, pagination, section, badge confirmed by `ls`). |
| Livewire | 4.4.9 [VERIFIED: composer.lock] | `#[Url]` props, `WithPagination` | `<x-filament::pagination>` emits `previousPage/gotoPage/nextPage('page')` which `WithPagination` provides. |
| PHP `intl` | present in DDEV and host [VERIFIED: `php -m`] | Optional: `Transliterator` for the trigram-snippet offset map | `Any-Latin; Latin-ASCII; Lower()` produced output identical to `kokpit_search_text` on the Czech/typography sample (see Pitfall 4). |
| spatie/laravel-tags | 4.12.0 [VERIFIED: composer.lock] | Tag filter source (`TagType::Knowledge`) | Existing filter in `ListKnowledgeArticles` uses `whereHas('tags', ...)` per tag. |

### Supporting
| Piece | Purpose | When to use |
|-------|---------|-------------|
| `App\Domain\Knowledge\Queries\FolderTree` | `has()`, `subtreeIds()`, `pathLabel()` | Folder filter (subtree) and the folder path on a result row; never take ids from the URL without `has()`. |
| `App\Domain\Reports\ReportFilters` pattern | Forged URL values dropped silently | Model for `SearchFilters::fromInput()`. |
| `Tests\Support\KnowledgeHostileCorpus` | Hostile Markdown bodies assembled at runtime | Snippet escaping tests (reuse `cases()`). |
| `Tests\Support\CanaryRegistry` / `KnowledgeFixtures` | Canary articles of all four kinds, article fixtures | Visibility proof. |

### Alternatives Considered
| Instead of | Could Use | Tradeoff |
|------------|-----------|----------|
| Four trigger-maintained section columns | One combined rows column | One column cannot be headlined per section, so the page could not name the matching section (D-01) without re-querying the row tables. |
| DB triggers for row text | Maintain the columns in `ChangeIncident*` Actions | Fixtures, factories and raw SQL would leave the document stale; the project enforces integrity in the database for every writer. |
| `ts_headline` for all snippets | Pure PHP snippets | D-10 locks `ts_headline`; a PHP fallback is still required for trigram-only hits. |
| Trigram `LIKE` substring | `%` / `word_similarity` thresholds | Similarity is typo tolerance (SRCH-05, out of scope); substring `LIKE` is deterministic and index-supported. **Recommendation: no similarity threshold at all.** |
| `websearch_to_tsquery` | Hand-built prefix tsquery | `websearch_to_tsquery` cannot do prefix matching (D-05 needs it). |

**Installation:** none.

**Version verification:** no package is added, so there is nothing to look up on a registry. Versions above were read from `composer.lock` and the running DDEV database in this session.

## Package Legitimacy Audit

No external package is installed by this phase (UI-SPEC "Packages" also states none). `gsd-tools query package-legitimacy check` was therefore not run; there is nothing to audit.

**Packages removed due to [SLOP] verdict:** none
**Packages flagged as suspicious [SUS]:** none

## Architecture Patterns

### System Architecture Diagram

```
 Browser (Admin)
   | GET /admin/knowledge-search?q=zlutoucky&kind[]=general&folder=<uuid>&page=2
   v
 KnowledgeSearchPage (Filament Page, #[AccessRule(AdminOnly)] + EnforcesPageAccessRule)
   |  bootEnforcesPageAccessRule -> 403 for Partner before any read
   |  untyped #[Url] props q, kind, tag, folder, client, project  (client-controlled)
   v
 SearchFilters::fromInput()  -- drops forged ids silently, caps q at 200 chars
 SearchQuery::parse(q)       -- NFC, words, tokens [\p{L}\p{N}\p{M}]+, INC-NNNN, short-query flag
   |
   +-- state A/B (no usable words): scoped list ordered by edited_at desc, id desc
   |
   +-- state C (words or INC number):
         KnowledgeSearch::forViewer()   = KnowledgeArticle::query()   <- PartnerScope + SoftDeletes (archived out)
            + sub-page-of-archived-hub exclusion (whereHas parent)
            + filters (kind IN, tags AND, folder subtree, client/project incl. via hub for sub-pages)
            + per word:  fts_w (search_vector @@ to_tsquery) OR trigram_w (LIKE on title/body/4 row cols, len >= 3)
            + OR incident_number = N                                  (D-03)
            ORDER BY number_hit DESC, title_hit DESC, ts_rank_cd DESC, edited_at DESC, id DESC
            paginate(20)                                              -> ids + total (phase 1, no big text)
              |
              v
         phase 2: same scoped builder, whereIn(ids), selectRaw ts_headline(body_md [+4 section cols for hubs])
              |  sentinels chr(2)/chr(3); '<' '>' translated to chr(4)/chr(5); sentinels stripped from the source first
              v
         SearchSnippet::fromHeadline()  or  ::fromFragment() (trigram-only hit, PHP window + offset map)
              |  split on sentinels, restore chr(4)/chr(5), e() every segment, wrap marked segments in <mark>
              v
         Blade: one <a> per row, snippet printed with {!! !!} only for that mark-only HtmlString
```

### Recommended Project Structure
```
app/Domain/Knowledge/Queries/
├── KnowledgeSearch.php        # builds on a scoped builder; ids+rank page; second phase for snippets
├── SearchQuery.php            # parsed query: words, tokens, incidentNumber, isShort, tsqueryText(), titleTsqueryText()
├── SearchFilters.php          # validated kind/tag/folder/client/project (pattern of ReportFilters)
└── SearchHit.php              # readonly DTO: article, snippet (HtmlString), matchedSection, cutStart/cutEnd
app/Domain/Knowledge/Support/
└── SearchSnippet.php          # the ONLY place that creates <mark>; escape-then-mark
app/Filament/Pages/KnowledgeSearchPage.php
resources/views/filament/pages/knowledge-search.blade.php
resources/css/kokpit-search.css (optional, registered like the other two Knowledge stylesheets)
database/migrations/2026_12_..._add_knowledge_search.php
lang/cs/knowledge.php            # new 'search' key group (UI-SPEC copy)
tests/Feature/Schema/KnowledgeSearchSchemaTest.php
tests/Feature/Knowledge/KnowledgeSearchQueryTest.php | KnowledgeSearchSnippetTest.php | KnowledgeSearchPageTest.php
tests/Isolation/KnowledgeSearchVisibilityTest.php
```

### Pattern 1: The migration (verified SQL, PG 18.6)

```sql
-- all of this was executed in a scratch database
CREATE TEXT SEARCH CONFIGURATION public.kokpit_cs (COPY = pg_catalog.simple);
ALTER TEXT SEARCH CONFIGURATION public.kokpit_cs
  ALTER MAPPING FOR asciiword, word, numword, asciihword, hword, numhword,
                    hword_asciipart, hword_part, hword_numpart
  WITH public.unaccent, pg_catalog.simple;

ALTER TABLE knowledge_articles
  ADD COLUMN search_causes text, ADD COLUMN search_timeline text,
  ADD COLUMN search_actions text, ADD COLUMN search_follow_ups text;

ALTER TABLE knowledge_articles ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
  setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(title, '')), 'A') ||
  setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(body_md, '')), 'B') ||
  setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(affected_system, '')), 'B') ||   -- see Open Question 2
  setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(search_causes, '')), 'C') ||
  setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(search_timeline, '')), 'C') ||
  setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(search_actions, '')), 'C') ||
  setweight(to_tsvector('public.kokpit_cs'::regconfig, coalesce(search_follow_ups, '')), 'C')
) STORED;
CREATE INDEX knowledge_articles_search_vector_index ON knowledge_articles USING gin (search_vector);
```

Verified behaviours: a non-superuser role that owns the database (`SET ROLE`) could create `pg_trgm`, `unaccent` and the configuration in `public` inside one transaction. `to_tsvector('public.kokpit_cs', 'Příliš žluťoučký kůň ...')` yields `'prilis':1 'zlutoucky':2 'kun':3`. Token types `file`, `host`, `url`, `email`, `int`, `version` stay mapped to `simple` only (not unaccented): a path stays one lowercase token, which is why the trigram leg is mandatory. The same configuration is created without `IF NOT EXISTS` (the statement has none); use a `DO` block guarded by `pg_ts_config` or accept a plain create, since `down()` drops it.

Trigram indexes follow the existing convention `{table}_{column}_search_index` over `kokpit_search_text(column)` with `gin_trgm_ops` (title, body_md, and each of the four row columns, plus `affected_system` if included). Planned index names are consumed by an existing test (Pitfall 7).

### Pattern 2: Row-text triggers (verified)

One `plpgsql` function per section (or one function with `TG_ARGV`), `AFTER INSERT OR DELETE OR UPDATE OF <text columns>, incident_id ... FOR EACH ROW`, recomputing only the affected hub:

```sql
UPDATE knowledge_articles SET search_causes = left((
    SELECT string_agg("text", E'\n' ORDER BY created_at, id) FROM incident_causes WHERE incident_id = i
  ), 50000) WHERE id = i;
```

Executed result: insert, update and delete of a cause changed `search_causes` and the generated `search_vector` in the same transaction. Notes for the planner:
- Column lists per table [VERIFIED: migration `2026_11_28_000200...` lines 51-62 and 103-111]: `incident_causes."text"`, `incident_timeline_entries."text"`, `incident_actions."text"`, `incident_follow_ups.title` and `.details` (`details` nullable). A follow-up contributes `title || ' ' || coalesce(details, '')`. `"text"` is a quoted identifier in the existing constraints (`btrim("text")`).
- Fire on `UPDATE OF` the text columns (and `incident_id`) only, so `CreateTaskFromFollowUp` (writes `task_id`, `task_linked_at`) and status changes do not touch the hub.
- The trigger writes only the four search columns: no `updated_at`, `edited_at` or `version_no` change, no Eloquent event, so no activity row and no stale-version conflict. The `ChangesIncidentEntries` path already holds a `lockForUpdate` on the hub, so the trigger's UPDATE runs inside a transaction that owns that lock.
- **Cap each section at 50 000 characters (`left(..., 50000)`).** Experiment: one 100 000-character section of unique words = 200 680 bytes of `tsvector`; body plus four such sections = 1 000 426 bytes, against the manual's limit "The length of a `tsvector`'s data (lexemes + positions) must be less than 1 megabyte" [CITED: postgresql.org/docs/18/textsearch-limitations.html]. With the body at 100 000 characters (CHECK constraint) plus four sections at 50 000, the worst case is about 200 KB + 4 x 100 KB = 600 KB.
- Words longer than 2 047 characters are ignored with a NOTICE, not an error (executed), so a pasted base64 blob does not break a save; the trigram leg still covers it.
- Rollback `down()` of the migration must drop the triggers and functions, the indexes, then the columns, then the configuration (a column that depends on the configuration blocks `DROP TEXT SEARCH CONFIGURATION`).

### Pattern 3: The match predicate and the ranking (verified shape and plan)

Per whitespace word `w` of the query: `(search_vector @@ to_tsquery('public.kokpit_cs', :fts_w)) OR (len(w) >= 3 AND (kokpit_search_text(title) LIKE ... OR kokpit_search_text(body_md) LIKE ... OR <row columns> LIKE ...))`, all words ANDed, OR `incident_number = :n`. `EXPLAIN (ANALYZE)` on 3 005 rows showed `BitmapOr` over `search_vector`, `body` trigram and `title` trigram indexes for both the union and the per-word shapes.

Insight for the planner: for a word of 3 or more characters the trigram substring match is a superset of the prefix full-text match (a prefix is a substring), so the trigram leg decides **which rows match**; the full-text leg adds rows only for words with punctuation the tokeniser splits (`max-count`) and, above all, supplies `ts_rank_cd` and the title weight tier. For a word under 3 characters only the full-text leg applies (D-07). Ranking:

```
ORDER BY (incident_number = :n) DESC NULLS LAST,        -- D-03/D-08, only when INC-NNNN / bare number rule fired
         title_hit DESC,                                 -- search_vector @@ to_tsquery('...:*A & ...:*A')  OR  every word LIKE in kokpit_search_text(title)
         ts_rank_cd(search_vector, :tsq) DESC,
         edited_at DESC, id DESC                         -- D-08; id breaks ties for stable pages
```

Executed proof that a single score is not enough: for `konfig:*` the title-only row ranked `1`, body-heavy rows ranked `56.8`, `56.4`, ... ; with `ORDER BY (search_vector @@ 'konfig:*A') DESC, ts_rank_cd DESC` the title hit came first. The weight-restricted query form is documented: "`supern:*A`" matches only weight-A lexemes with the prefix [CITED: postgresql.org/docs/18/textsearch-controls.html]. `ts_rank_cd` default weights `{0.1, 0.2, 0.4, 1.0}` for D, C, B, A (same page). Cost note: `ts_rank_cd` is evaluated for every matching row before `LIMIT`; 3 001 matching rows of ~15 KB each took 77 ms in the test database, which is acceptable for a single-company corpus.

### Pattern 4: The safe snippet pipeline (verified)

```sql
-- phase 2, only for the <= 20 ids of the page
ts_headline('public.kokpit_cs',
    translate(translate(body_md, chr(2)||chr(3)||chr(4)||chr(5), ''), '<>', chr(4)||chr(5)),
    to_tsquery('public.kokpit_cs', :tsq),
    'StartSel='||chr(2)||', StopSel='||chr(3)||', MinWords=15, MaxWords=35, MaxFragments=0')
```

1. **Strip** the four control characters from the source first (executed: a body containing `chr(2)`/`chr(3)` otherwise survives into the headline and would forge a `<mark>`).
2. **Neutralise `<` and `>`** by translating them to `chr(4)`/`chr(5)`. Executed: with default options `ts_headline` deleted `<b onclick="x()">`, `</b>`, `<script>` and `</script>` from the excerpt (output `{{žluťoučký}}  kůň  alert(1)  a < 5 > 3 &amp; text`); after the translate the markup stays in the excerpt as ordinary punctuation, so it can be shown as literal text as UI-SPEC requires. The manual confirms why escaping must happen anyway: "The output from `ts_headline` is not guaranteed to be safe for direct inclusion in web pages ... some simple XML tags are removed ... but this is not guaranteed to remove all HTML markup" [CITED: postgresql.org/docs/18/textsearch-controls.html].
3. **PHP** (`SearchSnippet`): split the string on `\x02`/`\x03`; for every segment `str_replace(["\x04", "\x05"], ['<', '>'], ...)` then `e(...)`; wrap marked segments in `<mark>...</mark>`; return an `HtmlString`. This is the only place that creates tags. Strip remaining C0 controls other than tab/newline from the output.
4. **Ellipsis**: the headline is a verbatim substring of the (translated) source in non-`HighlightAll` mode (executed: `strpos(doc, plain_headline)` returned positions 1, 2998 and 1213). Compute `cutStart = pos > 1` and `cutEnd = pos + char_length(plain) - 1 < char_length(doc)` in the same SQL so the view can print the UI-SPEC "…" without fetching the body into PHP.
5. **Which source**: for a general article, retrospective or sub-page headline `body_md`. For a hub headline `body_md`, then each section column, and pick the first field whose headline contains `chr(2)`; that field names the section label (D-01, UI-SPEC "Shoda v:"). Title-only match: headline of `body_md` returns its leading words (executed: no match gives the first words), with no section label.
6. **Trigram-only hit** (headline contains no sentinel): `ts_headline` cannot highlight inside a path token (executed: `users:*` against `/Users/example/key.pem` produced no highlight, `max & count` highlighted `--[[max]]-[[count]]=5`). Fallback in PHP `SearchSnippet::fromFragment($text, $words)`: fold the original text code point by code point with `Transliterator::create('Any-Latin; Latin-ASCII; Lower()')`, keep an array folded-index to original-index, `mb_strpos` the first folded word, cut a window of about 200 characters on the **original** text, mark the matching range, then the same escape-then-mark path. Do not compute the offset from `kokpit_search_text(text)` and reuse it on the original: executed, `kokpit_search_text('„test“ … – © ß æ ﬁ')` is `,,test" ... - (c) ss ae fi` (18 characters become 26), and Czech `„` `“` quotes already shift offsets.

Performance: `ts_headline` on 20 rows of the 3 005-row test corpus (bodies about 13 KB) took 24 ms in total.

### Pattern 5: Query parsing (PHP) and the safe tsquery

- Normalise: trim, NFC (`Normalizer::normalize`), collapse whitespace, reject over 200 characters (UI-SPEC validation message), cap at 10 words and 64 characters per word.
- FTS tokens: per word, runs of `[\p{L}\p{N}\p{M}]+`; each run becomes `run:*`, runs joined with ` & `. Executed: `to_tsquery('public.kokpit_cs', $$'max-count':*$$)` becomes `'max-count':* <-> 'max':* <-> 'count':*` (phrase semantics, not AND) and an input with `'`, `\`, `!` is either re-tokenised or yields an empty query, so feed `to_tsquery` only letter/digit/mark runs. `\p{M}` is included because decomposed input (`z` + U+030C) folds correctly in PostgreSQL (executed: `zlutoucky`, 9 characters).
- Words with no run (only punctuation) contribute only to the trigram leg when 3 or more characters; a query with no run at all is treated as empty (UI-SPEC "no-usable-words notice"). An empty tsquery also raises a NOTICE in PostgreSQL, so never send one.
- Title-tier tsquery: the same tokens as `run:*A`.
- `INC-NNNN` (D-03): whole trimmed query matching `/^INC-?(\d{1,9})$/iu` gives `incidentNumber`; the bare `^\d{1,9}$` form counts only when the kind filter is non-empty and every selected kind is `incident`. Cap at 9 digits (the column is `integer`). The text legs still run, so a text hit and the number hit may both appear, the number hit first.
- Short query notice (D-07): show when every word is under 3 characters (trigram leg unavailable for all words).

### Pattern 6: Visibility seam (D-17)

`KnowledgeSearch` takes a builder, never builds its own base. Its factory is `KnowledgeSearch::forViewer()` using `KnowledgeArticle::query()`, so `PartnerScope` (currently `DeniesPartners`: `WHERE 1 = 0` for a Partner [VERIFIED: app/Domain/Shared/Auth/DeniesPartners.php]) and the `SoftDeletes` scope apply; Phase 23 will replace the model's Partner constraint and search inherits it. Do not call `withoutGlobalScopes()` (an arch test already bans the bare call and `DB::table(`, see `tests/Support/EscapeHatchScanner.php`). Two extra predicates belong to the query, not to the list resources:
- sub-pages of an archived hub are excluded: `->where(fn ($q) => $q->where('kind', '<>', 'incident_page')->orWhereHas('parent'))` (`parent()` goes through the scoped model, so an archived or invisible hub drops its pages); see Open Question 1;
- client/project filters for a sub-page resolve through its hub, because `knowledge_articles_page_links_check` forces sub-pages to have null `client_id` and `project_id` [VERIFIED: migration 2026_11_28_000100, `CHECK (kind <> 'incident_page' OR (client_id IS NULL AND project_id IS NULL))`].

Counts, empty states and error messages must come from the scoped builder only, so "exists but you may not open it" is indistinguishable from "does not exist" (UI-SPEC copy rule).

### Anti-Patterns to Avoid
- **Raw input into `to_tsquery` / `websearch_to_tsquery`.** Syntax errors and phrase semantics (executed above).
- **Hiding sub-pages with a `parent_id IS NULL` / `kind` condition inside the search query** (D-04).
- **Relying on `ts_rank_cd` alone for "title above body"** (executed counter-example).
- **`ts_headline(... HighlightAll=true)` for a snippet:** returns the whole document and keeps `<b>`/`<script>` markup unescaped.
- **Printing a snippet with `{!! !!}` before escaping** or building `<mark>` anywhere but `SearchSnippet`.
- **Typed Livewire properties for URL filters** (a forged array throws a type error, a 500 instead of a silent drop); use `mixed` like `TimeReportPage`.
- **Storing results or the paginator in a public Livewire property** (client-visible, tamperable); compute per render or use `#[Computed]`.
- **`DB::table('knowledge_articles')`** or any join to the table that bypasses the scope.

## Don't Hand-Roll

| Problem | Don't Build | Use Instead | Why |
|---------|-------------|-------------|-----|
| Diacritics folding in SQL | Own character map | `kokpit_search_text()` and the `unaccent` dictionary inside `kokpit_cs` | Already installed, IMMUTABLE, tested; same rules in index and query. |
| Trigram predicate with escaped wildcards | String-built `LIKE` | `AccentInsensitiveSearch::where()` / `::pattern()` | Escapes `%`, `_`, `!`; test forbids `ilike`; index-matching expression is fixed. |
| Prefix full-text matching and ranking | Own scoring in PHP | `to_tsquery(... 'tok:*')`, `ts_rank_cd` | Index-backed, weights built in. |
| Excerpt selection | Own windowing for FTS hits | `ts_headline` (D-10) | Locked decision. (A small PHP window is needed only for trigram-only hits.) |
| HTML escaping | Regex stripping of tags | `e()` / `htmlspecialchars` on every segment | The only defense that does not depend on a tag list. |
| Folder subtree | Own recursive CTE | `FolderTree::subtreeIds()` and `has()` | Two queries, Czech order, depth rules already centralised. |
| Forged-URL filter handling | `findOrFail` / error messages | `ReportFilters`-style silent drop | No existence leak (UI-SPEC, D-17). |
| Pagination widget | Own pager | `<x-filament::pagination>` + `WithPagination` | Confirmed to emit `gotoPage(n, 'page')`. |
| Row-to-hub sync | Observers or Action code | Database triggers | Cover every writer incl. factories. |

**Key insight:** every hard part (folding, prefix, ranking, trigram, headline) already exists in PostgreSQL; the phase's real work is the three seams where text crosses a boundary: PHP to tsquery (injection and syntax), `ts_headline` to HTML (XSS and markup stripping), and query to scope (visibility).

## Common Pitfalls

### Pitfall 1: `ts_rank_cd` does not make titles outrank bodies
**What goes wrong:** success criterion 2 fails when a long body repeats the word.
**Why:** cover density sums occurrences; the A weight is only 1.0 against 0.4 for B (executed: 56.8 body-heavy vs 1.0 title hit).
**How to avoid:** lexicographic tiers (number, title hit, rank, `edited_at`, `id`). Test with a corpus where the body-only article repeats the word 50 times.
**Warning signs:** a test that asserts order with one occurrence each passes vacuously.

### Pitfall 2: `ts_headline` strips tags and is not XSS-safe
**What goes wrong:** either the visible `<script>` text vanishes (UI-SPEC wants it shown as characters) or markup reaches the page.
**How to avoid:** Pattern 4 steps 1-3. Add a rendering test over `KnowledgeHostileCorpus::cases()` that parses the response HTML and asserts the only element inside the snippet container is `<mark>`.

### Pitfall 3: Forged highlight through sentinel characters in the body
**What goes wrong:** a body containing the sentinel control characters produces fake `<mark>` segments (executed: they survive `ts_headline`).
**How to avoid:** strip `chr(2..5)` from the headline source in SQL; additionally make `SearchSnippet` ignore unbalanced sentinels.

### Pitfall 4: Offsets from folded text applied to original text
**What goes wrong:** misplaced snippet or highlight on Czech text with typographic quotes (`„` folds to two characters).
**How to avoid:** fold per code point and keep an index map (Pattern 4 step 6); verified ICU `Any-Latin; Latin-ASCII; Lower()` equals PostgreSQL on the sample `Příliš žluťoučký kůň`, `„test“ … – © ß æ ﬁ`, `ŠKOLA`, `İstanbul`. A mismatch only misplaces a window inside an article the viewer may already open; it can never leak another article.

### Pitfall 5: tsvector 1 MiB limit breaks the incident row save
**What goes wrong:** an incident with many long rows makes the trigger's `UPDATE` fail with "string is too long for tsvector", so adding a follow-up errors out.
**How to avoid:** `left(string_agg(...), 50000)` per section, as in Pattern 2; add a test that inserts rows beyond the cap and still saves.

### Pitfall 6: Dependent objects block the old migration's `down()`
**What goes wrong:** new indexes depend on `kokpit_search_text()`; `DROP FUNCTION kokpit_search_text(text)` now fails with "index ... depends on function" (executed).
**How to avoid:** see Pitfall 7.

### Pitfall 7: Existing tests that this phase breaks (update in the same pull request)
- `tests/Feature/Search/AccentInsensitiveSearchTest.php`: `accSearchIndexNames()` filters every index ending `_search_index` and asserts the list equals the twelve written out (lines ~94-146); the "rolls back to no function and no indexes" test (line 188) calls only the 2026_10_30 `down()`. Either name the new indexes without the `_search_index` suffix, or (recommended, keeps the CONTRIBUTING convention) extend the expected list and make the rollback test roll the new migration back first and forward again.
- `tests/Feature/Knowledge/KnowledgeNavigationTest.php:94-97` asserts the group is exactly `['Obecné znalosti', 'Incidenty', 'Retrospektivy']`; it becomes four entries ending in `Hledání`. The sentence in its header comment ("search is Phase 22") can be updated.
- `tests/Support/PartnerMatrix.php` "Admin pages" block (lines 233-244): add the new page class (`'admin' => true, 'partner' => false`). `tests/Feature/Schema/KnowledgeTablesTest.php` names constraints/indexes with `toContain`, so new indexes do not break it.
- CONTRIBUTING "Search" paragraph (line 130) should gain the knowledge-search sentence (what `kokpit_cs` is, that triggers maintain the row text).

### Pitfall 8: Trigram leg below 3 characters
`LIKE '%ab%'` is correct but cannot use the index (full scan); skip the trigram leg for words under 3 characters (D-07) instead of running it.

### Pitfall 9: Generated column is frozen to the configuration
Changing the `kokpit_cs` mapping later does not re-index existing rows; a later migration must rewrite the column (drop and re-add). Note it in the migration docblock.

### Pitfall 10: `KnowledgeArticle` rows now carry large columns
`select *` (Eloquent default) will load `search_vector` and four text columns on every article read. The list screens already select explicit columns; the view/edit screens do not. Acceptable at this scale; optionally add the vector to the model's `$hidden` and select explicit columns in the search query.

### Pitfall 11: UI-SPEC "keep previous results on failure" has no state to keep
Results are recomputed on every render. Implement the danger toast plus an empty list region (report the exception with `report()`, never show SQL), and tell the owner if keeping the last page is wanted; do not store results in a public property to emulate it.

## Code Examples

### Typed-safe tsquery text (PHP sketch)
```php
// Source: verified behaviour above; tokens limited to letters, digits, marks so to_tsquery cannot error.
preg_match_all('/[\p{L}\p{N}\p{M}]+/u', $word, $m);
$fts = implode(' & ', array_map(static fn (string $t): string => $t.':*', $m[0]));   // 'max:* & count:*'
$title = implode(' & ', array_map(static fn (string $t): string => $t.':*A', $m[0]));
// bind as the second argument of to_tsquery('public.kokpit_cs', ?)
```

### Trigram leg with the existing helper
```php
// Source: app/Domain/Shared/Database/AccentInsensitiveSearch.php (existing)
$query->where(function (Builder $word) use ($w, $tsq): void {
    $word->whereRaw("search_vector @@ to_tsquery('public.kokpit_cs', ?)", [$tsq]);

    if (mb_strlen($w) >= 3) {
        foreach (['title', 'body_md', 'search_causes', 'search_timeline', 'search_actions', 'search_follow_ups'] as $column) {
            AccentInsensitiveSearch::where($word, 'knowledge_articles.'.$column, $w, 'or');
        }
    }
});
```

### EXPLAIN assertion (copy of the repo pattern)
```php
// Source: tests/Feature/Search/AccentInsensitiveSearchTest.php accSearchPlan(): enable_seqscan/indexscan off, then explain
expect($plan)->toContain('Bitmap Index Scan')
    ->toContain('knowledge_articles_search_vector_index')
    ->toContain('knowledge_articles_body_md_search_index');
```

### Escape-then-mark (PHP sketch)
```php
// Source: design from the verified headline pipeline
$out = '';
foreach (preg_split('/([\x02\x03])/', $headline, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
    if ($part === "\x02") { $marked = true; continue; }
    if ($part === "\x03") { $marked = false; continue; }
    $text = e(str_replace(["\x04", "\x05"], ['<', '>'], $part));
    $out .= ($marked ?? false) ? '<mark>'.$text.'</mark>' : $text;
}
return new HtmlString($out);
```

## State of the Art

| Old Approach | Current Approach | When Changed | Impact |
|--------------|------------------|--------------|--------|
| Hunspell `cs_CZ` dictionary | `simple` + `unaccent` configuration plus prefix and trigram | accepted for v1.1 (STATE.md) | No stemming; inflection is covered by prefix and substring. |
| Trigger-built `tsvector` | `GENERATED ALWAYS AS ... STORED` with a constant regconfig | PG 12+; verified on 18.6 | No trigger for title/body; trigger only for other tables' text. |
| STACK.md column name `body_markdown` | actual column `body_md` | Phase 18 migration | Use `body_md` everywhere. |

**Deprecated/outdated:** the STACK.md sketch uses `body_markdown` and `kokpit_search_text(body_markdown)`; both are wrong for this repository.

## Assumptions Log

| # | Claim | Section | Risk if Wrong |
|---|-------|---------|---------------|
| A1 | The Zerops managed PostgreSQL lets the deploy role create `kokpit_cs` in `public` (works for a non-superuser database owner here; not tested on Zerops) | Summary, Pattern 1 | Migration fails on deploy; mitigation: operator creates the configuration first, or the migration skips creation when it exists. STATE.md already lists this as a research flag. |
| A2 | Sub-pages of an archived hub should be excluded from search (D-02 spirit; PD-4 says archiving is not cascaded) | Pattern 6 | If the owner wants them found, drop the `whereHas('parent')` predicate. |
| A3 | State A (empty query) should exclude sub-pages from the "recently changed" list; states B and C include them | Open Question 1 | A sub-page appears in a list that INC-03 says must not contain it, or the reverse. |
| A4 | `affected_system` is worth indexing in the hub document (weight B) although D-01 does not list it | Pattern 1, Open Question 2 | Adds a column to the vector; harmless if the owner declines. |
| A5 | 50 000 characters per section is an acceptable cap | Pattern 2 | Very large post-mortems would not be fully searchable; a larger cap is safe up to about 100 000 for one section but not for all four. |
| A6 | Tag filter keeps the existing AND semantics (every selected tag), matching `ListKnowledgeArticles` | Filters | If OR is wanted, change one loop. |
| A7 | PG `unaccent` and ICU `Latin-ASCII` agree for all realistic Czech/English text (verified on a sample, not exhaustively) | Pitfall 4 | A slightly misplaced trigram window; never a leak. |

## Open Questions (RESOLVED)

1. **Sub-pages in states A and B, and sub-pages of an archived hub.**
   - Known: D-04 forbids hiding sub-pages inside the search query; INC-03 says they stay out of every list; D-15 lists "most recently changed knowledge" with an empty query and "matching knowledge by change date" for filters only. PD-4: archive is not cascaded.
   - Unclear: whether D-15's lists count as lists.
   - Recommendation: state A excludes sub-pages; state B includes them only when the kind filter selects "Podstránka incidentu"; state C always includes them; sub-pages of an archived hub are excluded everywhere. RESOLVED: adopted as PD-22-1 and PD-22-2 in 22-01 (state A excludes sub-pages; state B includes them only for the sub-page kind; sub-pages of an archived hub are never found).
2. **Index `affected_system` of the hub?** Recommended yes (free in a generated column, a natural query); not in D-01's list. RESOLVED: not indexed, PD-22-3 in 22-01 (D-01 names only title, body and the four row sections; adding it later is one migration).
3. **Bare-number rule wording.** "Kind filter is set to incidents" is read as: non-empty and only `incident` selected. RESOLVED: adopted as PD-22-4 in 22-01.
4. **Production rights check.** Add a `kokpit:deploy:verify` readiness check for `kokpit_cs` (the repo already gates on `CzechCollation::isAvailable()`), or keep the migration as the only gate? RESOLVED: the check is added in 22-06 (PD-22-9).

## Environment Availability

| Dependency | Required By | Available | Version | Fallback |
|------------|------------|-----------|---------|----------|
| PostgreSQL (DDEV `db`) | all schema and query work | yes | 18.6 | none needed |
| `pg_trgm` / `unaccent` | trigram leg, `kokpit_cs` | yes | 1.6 / 1.1 | already installed by the 2026_10_30 migration |
| DDEV | running Pest | yes (running, `kokpit` project) | v1.25.6 | none |
| PHP `intl` | optional `Transliterator` for the trigram snippet | yes (DDEV and host) | bundled | a small own char map for Latin-1/Latin Extended-A, or skip highlight on mismatch |
| Zerops managed PostgreSQL | production rights for `CREATE TEXT SEARCH CONFIGURATION` | not verifiable here | unknown | operator pre-creates `public.kokpit_cs` as the database owner; migration guarded by a `pg_ts_config` existence check |

**Missing dependencies with no fallback:** none found.
**Missing dependencies with fallback:** managed-PostgreSQL rights (see A1).

## Validation Architecture

### Test Framework
| Property | Value |
|----------|-------|
| Framework | Pest 5.3.7 (+ pest-plugin-laravel 5.0) [VERIFIED: composer.lock] |
| Config file | `phpunit.xml` (DB `kokpit_test`, suites Unit, Arch, Feature, Isolation, Concurrency, Audit) |
| Quick run command | `ddev exec php -d memory_limit=1G vendor/bin/pest --filter=KnowledgeSearch` (after the merge, not in a worktree) |
| Full suite command | `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency` (no `--parallel`) |

### Phase Requirements to Test Map
| Req ID | Behavior | Test Type | Automated Command | File Exists? |
|--------|----------|-----------|-------------------|-------------|
| SRCH-01 | Page lists in Knowledge group last, admin only, Partner 403; global search returns no knowledge result | feature + arch | `pest tests/Feature/Knowledge/KnowledgeSearchPageTest.php` and `KnowledgeNavigationTest.php` | Wave 0 (page test new; nav test update) |
| SRCH-02 | `zlutoucky` finds `žluťoučký`; case; prefix; title above body (body repeats word 50x); AND of words; INC-NNNN first | feature (DB) | `pest tests/Feature/Knowledge/KnowledgeSearchQueryTest.php` | Wave 0 |
| SRCH-02 | `kokpit_cs`, generated vector, triggers keep hub document in sync, section cap, indexes used (EXPLAIN with seqscan off) | schema | `pest tests/Feature/Schema/KnowledgeSearchSchemaTest.php` | Wave 0 |
| SRCH-03 | Snippet escaping over `KnowledgeHostileCorpus`, only `<mark>` live, sentinels in body harmless, ellipsis flags, section label | feature | `pest tests/Feature/Knowledge/KnowledgeSearchSnippetTest.php` | Wave 0 |
| SRCH-03 | Filters (kind, tag AND, folder subtree, client, project, sub-page via hub), URL round trip, forged values dropped, pages of 20 (45 articles), notices | feature (Livewire) | `pest tests/Feature/Knowledge/KnowledgeSearchPageTest.php` | Wave 0 |
| SRCH-03 | Canary articles of all four kinds plus canary text in an incident row: Admin finds them; Partner A, Partner B, partner without a client, guest get no result, count, title or snippet | isolation | `pest tests/Isolation/KnowledgeSearchVisibilityTest.php` | Wave 0 |
| SRCH-04 | Sub-page found though absent from lists; `/Users/example/` segment, `nginx` inside `/etc/nginx/nginx.conf`, a `--max-count` flag, text in a follow-up | feature (DB) | `pest tests/Feature/Knowledge/KnowledgeSearchQueryTest.php` | Wave 0 |
| D-17 | Page declared in `PartnerMatrix`; audit stays green | audit | `ddev exec vendor/bin/pest --testsuite=Audit` | update existing `tests/Support/PartnerMatrix.php` |

### Sampling Rate
- **Per task commit (worktree):** formatting and static analysis only (no DB): `vendor/bin/pint --test` on touched files; `scripts/check-sensitive.sh`.
- **Per wave merge:** the filtered Pest command above, after migrating on the HEAD branch.
- **Phase gate:** full suite as CI runs it plus the Audit suite, green before `/gsd-verify-work`.

### Wave 0 Gaps
- [ ] `tests/Feature/Schema/KnowledgeSearchSchemaTest.php` — configuration, generated column, triggers, caps, EXPLAIN, rollback and roll-forward.
- [ ] `tests/Feature/Knowledge/KnowledgeSearchQueryTest.php`, `KnowledgeSearchSnippetTest.php`, `KnowledgeSearchPageTest.php`.
- [ ] `tests/Isolation/KnowledgeSearchVisibilityTest.php` — canaries (extend `CanaryRegistry` with an incident-row canary text if the existing canary incident has no rows).
- [ ] Update `AccentInsensitiveSearchTest.php` expected index list and rollback test, `KnowledgeNavigationTest.php` item list, `PartnerMatrix.php`.
- [ ] Corpus fixture helper (fictional Czech text, path, flag, hub with rows, 45-article set) in `tests/Support`.
- [ ] No framework install needed.

## Security Domain

`security_enforcement` is enabled (absent = enabled), ASVS level 1.

### Applicable ASVS Categories

| ASVS Category | Applies | Standard Control |
|---------------|---------|-----------------|
| V2 Authentication | no (panel auth unchanged) | existing panel login and 2FA |
| V3 Session Management | no | existing |
| V4 Access Control | yes | `#[AccessRule(Audience::AdminOnly)]` + `EnforcesPageAccessRule`; query on `KnowledgeArticle::query()` (PartnerScope, SoftDeletes); `PartnerMatrix` row |
| V5 Input Validation / Output Encoding | yes | tokenised tsquery, bound parameters, `AccentInsensitiveSearch` wildcard escaping, `e()` before `<mark>`, UUID/existence validation of filters, length caps |
| V6 Cryptography | no | none |
| V7 Error handling and logging | yes | generic toast, `report()` for the exception, query text never written to the activity log |

### Known Threat Patterns for Laravel + Livewire + PostgreSQL FTS

| Pattern | STRIDE | Standard Mitigation |
|---------|--------|---------------------|
| Stored XSS through the body shown in a snippet | Tampering / Elevation | strip sentinels, neutralise `<>`, escape every segment, `<mark>` built only in `SearchSnippet`; test over `KnowledgeHostileCorpus` |
| tsquery injection / syntax error / phrase operator smuggling | Tampering / DoS | tokens limited to `[\p{L}\p{N}\p{M}]+`, always bound, never raw `to_tsquery` input |
| `LIKE` wildcard abuse (`%`, `_`) | DoS | `AccentInsensitiveSearch::pattern()` escaping |
| Resource exhaustion (long query, many words, huge `ts_rank_cd` set) | DoS | 200-character and 10-word caps, per-word length cap, 20 per page, headline only for the page |
| Partner or other account learns an article exists through result, count, snippet, section label, error text or timing | Information disclosure | one scoped builder for ids, count and headlines; identical empty state; forged filter ids dropped silently |
| IDOR through forged `client`/`project`/`folder`/`tag` in the URL or Livewire payload | Information disclosure | validate type, existence and project-belongs-to-client server side; ignore otherwise |
| SQL injection through identifiers | Tampering | identifiers only from constants; every user value bound |
| Forged highlight (sentinels in a body) | Spoofing | sentinel strip in SQL and unbalanced-sentinel tolerance in PHP |

## Sources

### Primary (HIGH confidence)
- Executed experiments on PostgreSQL 18.6 (DDEV `db`, scratch databases created and dropped): `kokpit_cs` creation as a non-superuser owner, generated `tsvector` with weights, prefix/accent/AND matching, trigram `LIKE` and `EXPLAIN` plans, `ts_headline` tag stripping and sentinel behaviour, `to_tsquery` quoting cases, unaccent length changes, ICU transliterator parity, trigger sync, vector size limit.
- Repository files read this session: `database/migrations/2026_10_30_000100_add_accent_insensitive_search.php`, `2026_11_25_000100_create_knowledge_articles_table.php` (lines 52-63: `kind`, `title`, `body_md`, `edited_at`), `2026_11_28_000100_...`, `2026_11_28_000200_...` (lines 51-62, 103-111), `app/Domain/Shared/Database/AccentInsensitiveSearch.php`, `app/Domain/Shared/Auth/DeniesPartners.php` and `PartnerScope.php`, `app/Domain/Knowledge/Models/KnowledgeArticle.php`, `ChangesIncidentEntries`, `FolderTree`, `ListKnowledgeArticles` (tag filter), `TimeReportPage`, `ReportFilters`, `AdminPanelProvider` (global search opt-in), `tests/Support/PartnerMatrix.php` (lines 233-244), `tests/Feature/Search/AccentInsensitiveSearchTest.php`, `tests/Feature/Knowledge/KnowledgeNavigationTest.php` (lines 94-97), `tests/Arch/KnowledgeSeamTest.php` (global search pin), `tests/Support/EscapeHatchScanner.php`, `tests/Support/KnowledgeHostileCorpus.php`, `composer.lock` versions.
- [PostgreSQL 18 manual, 12.11 Limitations](https://www.postgresql.org/docs/18/textsearch-limitations.html): lexeme under 2 KB, 256 positions, positions 1 to 16 383, tsvector data under 1 MB.
- [PostgreSQL 18 manual, 12.3 Controlling Text Search](https://www.postgresql.org/docs/18/textsearch-controls.html): `ts_headline` options and the not-safe-for-web warning, `ts_rank_cd` weights and normalisation, weight-restricted prefix lexemes in `to_tsquery`.

### Secondary (MEDIUM confidence)
- `.planning/research/STACK.md` Search section (design sketch; corrected for `body_md`), `.planning/research/PITFALLS.md` and `SUMMARY.md` as referenced by CONTEXT.md (not re-read in full; the executed experiments supersede them where they differ).

### Tertiary (LOW confidence)
- None.

## Metadata

**Confidence breakdown:**
- Standard stack: HIGH, nothing new; versions read from `composer.lock` and the live database.
- Architecture: HIGH for the database objects and the snippet pipeline (executed); MEDIUM for the Livewire page structure (not executed; patterns copied from `TimeReportPage` and `x-filament::pagination` source).
- Pitfalls: HIGH, each was reproduced or read from the code; the list of existing tests to update comes from reading them.

**Research date:** 2026-11-28
**Valid until:** 2026-12-28 (stable; re-check only if PostgreSQL major version or the Filament pagination component changes)
