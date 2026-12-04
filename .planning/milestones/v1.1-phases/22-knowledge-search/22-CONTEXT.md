# Phase 22: Knowledge Search - Context

**Gathered:** 2026-11-28
**Status:** Ready for planning

<domain>
## Phase Boundary

Admin finds any piece of knowledge from one dedicated Knowledge search page in the Knowledge menu group: general articles, incidents (including their structured rows), incident sub-pages and retrospectives. Search ignores diacritics and case, matches word prefixes, ranks title matches above body matches, finds text inside code, paths and commands, shows safe highlighted snippets, filters by kind, tag, folder, client and project, and never returns a result the viewer may not open. The Filament global search in the panel header shows no knowledge results.

Requirements: SRCH-01..SRCH-04. Client sharing and the AI export are Phase 23; semantic search, Czech stemming and typo tolerance are out of v1.1 (SRCH-05).

</domain>

<decisions>
## Implementation Decisions

### What is searched (SRCH-01, SRCH-04)
- **D-01:** The structured rows of an incident (causes, timeline entries, actions taken, follow-ups) are searchable. A match inside one of them returns the incident hub as the result, and the snippet shows which section matched. The hub's search document is therefore built from the title, the Markdown body and the text of these rows.
- **D-02:** Archived articles are never searched and there is no switch to include them. They are found only by restoring them from the list. This holds for every kind, including archived retrospectives.
- **D-03:** An incident is found by its number even when the number is not in its text. A query of the form `INC-NNNN` gives an exact number match that ranks above every text match. The bare number `42` is recognised as an incident number only when the kind filter is set to incidents.
- **D-04:** Incident sub-pages are searchable although they stay out of every list; hiding them from listings must never be applied inside the search query. Retrospectives are searchable as a normal kind. The retrospective time overview is a snapshot outside the Markdown body and is never searched.

### Matching and ranking (SRCH-02, SRCH-04)
- **D-05:** Several words in a query are joined with AND, and each word matches as a prefix. A further word narrows the result. The tsquery is built in PHP from folded tokens, never from raw input.
- **D-06:** A trigram leg runs always, as a union with the full-text leg, not only when the full-text leg returns few rows. It is what finds fragments of paths, commands and flags (`nginx` in `/etc/nginx/nginx.conf`, a flag in a shell command), because the default parser keeps a path as one token.
- **D-07:** A query shorter than three characters uses prefix full-text only, and the page shows a notice that paths and commands are searched from three characters on. There is no minimum length.
- **D-08:** Ranking: title weight A above body weight B (`ts_rank_cd`), the exact `INC-NNNN` match above everything, and the date of last change (newest first) breaks ties.

### Result presentation (SRCH-03)
- **D-09:** A result row shows a kind badge, the folder path (for an incident its number and status), the client and the project (a sub-page shows the client and project of its incident hub), the title and one snippet. Tags and the change date are not shown on the row.
- **D-10:** One snippet of about 200 characters per result, produced by `ts_headline` only for the visible page of results. Any markup of the article body appears escaped; the highlight is added after escaping (sentinel characters, then `<mark>`).
- **D-11:** Results are paged in classic pages of 20, the same way as the other lists in the panel.
- **D-12:** A result for an incident sub-page opens the sub-page view directly (D-11 of Phase 21) and shows the breadcrumb "incident number, then sub-page type". A result for a hub, an article or a retrospective opens its own view screen.

### Page and filters (SRCH-01, SRCH-03)
- **D-13:** The search runs on submit (Enter), not while typing. The query and every filter live in the query string, so a result can be reloaded and shared between tabs.
- **D-14:** Filters: kind (multi-select), tag (multi-select, knowledge tags only), folder (a selected folder includes all its subfolders), client and project (single select). Filters combine with AND.
- **D-15:** With an empty query the page shows a short help (no diacritics needed, prefix match, paths and commands from three characters) and below it the most recently changed knowledge. Filters without a query list the matching knowledge by change date.
- **D-16:** The page is the last item of the Knowledge menu group, after General knowledge, Incidents and Retrospectives. No other list gets its own search box in this phase, and knowledge resources do not opt in to the Filament global search.

### Visibility (SRCH-03)
- **D-17:** The search query only adds predicates to an already scoped builder. It shares one scope with the listings (the same Partner scope class and Policies), so the two cannot diverge. The page is declared in the Partner permission matrix and the Partner route rules in the same pull request, and canary articles prove that no account gets a result, title or snippet of an article it cannot open.

### Claude's Discretion
- Exact PostgreSQL objects: the `kokpit_cs` text-search configuration (`simple` plus `unaccent`), the generated `search_vector` column and its GIN index, the trigram indexes on top of `kokpit_search_text()`, and how the text of incident rows reaches the hub's search document (generated column cannot read other tables, so a trigger or a maintained column is the planner's and researcher's choice).
- The similarity threshold of the trigram leg and how the two legs are merged and ranked together.
- Czech wording, icons, the exact empty-state copy and the notice for short queries, the layout of filters on the page, and the cap on body length that goes into the vector.
- The Livewire page structure and how snippets are rendered safely in Blade.

</decisions>

<canonical_refs>
## Canonical References

**Downstream agents MUST read these before planning or implementing.**

### Phase scope and requirements
- `.planning/ROADMAP.md` §"Phase 22: Knowledge Search" (goal, five success criteria) and its Research flags line (`kokpit_cs` rights on managed PostgreSQL, generated-column immutability, `ts_headline` with accents)
- `.planning/REQUIREMENTS.md` — SRCH-01..SRCH-04, INC-03 (the "searchable" clause is proven by SRCH-04)
- `.planning/STATE.md` — Blockers/Concerns for this milestone

### Prior decisions
- `.planning/phases/21-incidents-and-retrospectives/21-CONTEXT.md` — D-01/D-02 (incident rows are separate tables), D-08..D-11 (sub-pages and their breadcrumb), D-19 (Admin only, Partner matrix declarations)
- `.planning/phases/19-folders-tags-and-version-history/19-CONTEXT.md` — folders, knowledge tags, client and project links used as filters
- `.planning/phases/18-knowledge-articles-and-secret-guard/18-CONTEXT.md` — single save path, archived list switch, fail-closed Partner scope, notes on `kokpit_search_text()` as the base for this phase

### Research
- `.planning/research/STACK.md` §Search — `kokpit_cs` configuration, generated `tsvector`, trigram leg, `ts_headline` only for the visible page, short-query fallback
- `.planning/research/SUMMARY.md` and `.planning/research/PITFALLS.md` — `ts_headline` is not HTML safe (sentinel characters, escape, then `<mark>`), Czech full-text assumptions, Partner side channels through search and snippets
- `.planning/research/ARCHITECTURE.md` — `KnowledgeSearch` query class that only adds predicates to a scoped builder, own search page outside the global search

### Existing code
- `database/migrations/2026_10_30_000100_add_accent_insensitive_search.php` — `kokpit_search_text()` and the trigram index pattern, including the `EXPLAIN` test to copy for `search_vector`
- `app/Domain/Shared/Database/AccentInsensitiveSearch.php` — accent-insensitive helper to reuse
- `database/migrations/2026_11_25_000100_create_knowledge_articles_table.php` and `2026_11_28_000200_create_incident_entry_and_time_overview_tables.php` — article table (all kinds) and the incident row tables to be indexed
- `app/Domain/Knowledge/Enums/ArticleKind.php`, `app/Domain/Knowledge/Actions/SaveArticle.php` — kinds and the single write path; changes of incident rows go through `ChangeIncidentCauses`, `ChangeIncidentTimeline`, `ChangeIncidentActions`, `ChangeIncidentFollowUps`

</canonical_refs>

<code_context>
## Existing Code Insights

### Reusable Assets
- `kokpit_search_text()` (lower of unaccent, IMMUTABLE) with GIN trigram indexes and `AccentInsensitiveSearch::where()`: base of the trigram leg.
- `ArticleKind` and the Knowledge menu group created in Phase 18 and filled in Phase 21: the search page is added to the group.
- Knowledge tag type, folder tree and client/project links from Phase 19: the filter sources.
- Partner matrix (`PartnerMatrix`, `RouteRules`) and the Partner audit harness: the search page and its Livewire component are declared there.

### Established Patterns
- Kokpit panel `->globalSearch()->globalSearchResourceOptIn()` where only Client, Project and Task opt in: knowledge resources must not opt in.
- All Czech UI text lives in `lang/cs`; fixtures are fictional and secret-guard fixtures are assembled at runtime.
- Migrations run only after the merge into the HEAD branch, not in a worktree.

### Integration Points
- A new `KnowledgeSearch` query class in `app/Domain/Knowledge/` (Queries) and a new Filament page in the Knowledge group.
- The incident row Actions (`ChangeIncident*`) are the points where the hub's search document must stay in sync with the row tables.
- The hub, sub-page, article and retrospective view screens are the result targets.

</code_context>

<specifics>
## Specific Ideas

- Acceptance corpus is fictional Czech text: `zlutoucky` must find `žluťoučký`; a fictional `/Users/example/` path segment and a command-line flag must be found; a word prefix must find the full word.
- Search must work for the hub through its structured rows: a query that appears only in a follow-up returns the incident and names the section.

</specifics>

<deferred>
## Deferred Ideas

- Including archived articles through a switch (decided against for v1.1; revisit if restoring from the list proves awkward).
- Search boxes inside the individual lists that hand the query to the search page (more Partner-matrix surface for little gain now).
- Live search while typing with debounce.
- Semantic search, Czech stemming, typo tolerance (SRCH-05, future requirements).

### Reviewed Todos (not folded)
- "Redesign unreadable time report layout" (`2026-10-14-redesign-unreadable-time-report-layout.md`): keyword match only, unrelated to knowledge search.

</deferred>

---

*Phase: 22-Knowledge Search*
*Context gathered: 2026-11-28*
