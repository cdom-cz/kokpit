# Phase 23: Client Sharing and AI Export - Context

**Gathered:** 2026-11-29
**Status:** Ready for planning

<domain>
## Phase Boundary

Admin shares selected general articles with the client they belong to; a Partner reads exactly those and nothing else in a flat, read-only list; and every non-sensitive article can be taken out as canonical AI-readable Markdown (YAML front matter plus the original body), with a Copy as Markdown for AI action. A sensitive article is never shared and never exported. The Partner audit is extended with knowledge canaries for every visibility state.

The database already holds `knowledge_articles.client_visible` with a CHECK that it needs a client and is never combined with `sensitive` (Phase 18 migration `2026_11_25_000100_create_knowledge_articles_table.php`). This phase adds the switch, the Partner screens and the export; it adds no new article capability.

</domain>

<decisions>
## Implementation Decisions

### Sharing switch (SHARE-01, SEC-04)
- **D-01:** The switch is a header action on the article view screen ("Share with client" / "Stop sharing"), Admin only, with a confirmation dialog. It is not part of the edit form and does not go through `SaveArticle`, so it never creates a version and never touches the stale check or the secret guard. It writes `client_visible` and one activity-log row (metadata only).
- **D-02:** The action is offered only for a general article (`ArticleKind` general) that is linked to a client, not sensitive and not archived. It is never offered for incidents, sub-pages or retrospectives, or for an article without a client link.
- **D-03:** The confirmation dialog states that the Partner of that client will read the article as it is now and after every later edit, with no approval step, and that its images are shown too.
- **D-04:** Sharing is withdrawn automatically, in the same transaction, whenever the article stops qualifying: it is marked sensitive, its client link is removed or changed, or its kind changes (**owner-resolved 2026-11-29: the kind cause is vacuous, the DB trigger freezes the kind, so only the sensitive and client-link causes are implemented**). Sharing never carries over to another client. The Admin sees a notification that sharing was withdrawn and why. The DB CHECK stays as the backstop.
- **D-05:** An archived shared article is invisible to the Partner (soft delete). The flag stays set, so a restore makes it shared again. This is accepted and documented in the restore confirmation text.

### Partner reading (SHARE-02, SHARE-03, SHARE-04)
- **D-06:** The Partner sees the current body at once after every Admin edit. No published-version concept, no new column.
- **D-07:** A separate "Znalosti" item in the Partner navigation, next to projects, tasks and invoices, always present, with an empty state when nothing is shared. The list is flat and read-only: title, project, date of last change, ordered by change date newest first, with a title filter only. No folders, tags, kind, versions, search or edit actions. The Phase 22 search page stays Admin only.
- **D-08:** The detail screen shows the title, the rendered body (same `KnowledgeMarkdown` renderer), the project and the change date. No version information, no breadcrumb into folders.
- **D-09:** An article linked to a project is visible to the Partner only while that project is visible to them. The filter reuses the Partner scope of `Project` (own client, `client_visible`, client not archived), so the two cannot diverge. When the project is not visible the article is hidden entirely: not in the list, and its URL returns 404.
- **D-10:** Partner access to knowledge is a single scope: `KnowledgeArticle` implements `constrainForPartner` for shared articles only (client match, `client_visible`, general kind, not sensitive, not archived, project rule). Every Partner screen, route and image read goes through it. Policies stay fail-closed for every other ability.
- **D-11:** Images of a shared article are served to the Partner through the existing authorised route `/knowledge/attachments/{uuid}` (Phase 20 D-10, D-14). The authorisation widens to "the viewer may open the owning article", which for a Partner means the article is visible by D-10. No new route. The security headers and no-bucket-URL rules of Phase 20 stay unchanged. An image of an unshared, sensitive or foreign article gives the Partner the same 404 as an unknown uuid.
  - **Amendment (2026-12-03, owner decision on review WR-02):** this narrows D-11. A Partner gets only the images that the current version of the visible article references; an image removed or redacted from the text answers the same 404 at once, although an earlier version still keeps its row. The Admin is unchanged. A browser may keep its private cached copy for up to five minutes (Phase 20 D-12).

### AI export format (AI-01)
- **D-12:** One class composes the canonical export from the article and is the single source of truth. The Copy action, the tests and every future surface use that output. Key order is fixed and the output is deterministic for a given article state.
- **D-13:** The export is a YAML front matter block followed by the original Markdown body, byte for byte unchanged (including `kokpit-attachment:<uuid>` image references; no URLs and no binary data are ever exported).
- **D-14:** Front matter carries content metadata with names instead of UUIDs: title, kind, folder path, tags, client name, project name, last-change time, version number and article id. For an incident also its number, severity, status, occurrence time with its zone and the affected system; for a sub-page the page type and the incident number; for a retrospective the project. The `sensitive` flag, the share flag, internal relation ids and the search columns are never exported. All scalar values are quoted or escaped so a title can never break out of the YAML.
- **D-15:** The export applies to every non-sensitive article of every kind (general, incident hub, sub-page, retrospective), Admin only. Structured incident rows (causes, timeline, actions, follow-ups) and the retrospective time overview are not merged into the body; only the Markdown body is exported.
  - **Amendment (2026-12-03, owner decision on review WR-04, quick 261203-n0y):** sensitive content is a sensitive article or incident and every sub-page of a sensitive incident (archived hub included). The default export refuses all of it; the Admin can still export it through the panel action after confirming a warning (D-17).

### Copy as Markdown for AI (AI-02, SEC-04)
- **D-16:** The action follows the task detail pattern (`ViewTask::copyMarkdownAction`): a header action on the article view screen opens a modal with a read-only preview of the export and a copy button. The text is built on the server when the modal fills, and the fill re-checks access (`/livewire/update` is public). There is no new HTTP route and no file download in this phase. The same action appears on the view screens of incidents, sub-pages and retrospectives.
- **D-17:** For a sensitive article the action stays visible but disabled, with a tooltip explaining that sensitive articles are left out of AI exports. **This deliberately amends success criterion 5 of ROADMAP.md** ("offers no ... action"): the criterion is read as "cannot be run". The export class refuses a sensitive article (403 semantics, a dedicated exception), so a forged Livewire call is refused too. The sensitive article's body never appears in the page HTML or the modal state (**owner-resolved 2026-11-29: read as the export text only; the Admin view of a sensitive article renders its body as in Phase 18**).
  - **Amendment (2026-12-03, owner decision, quick 261203-n0y):** this replaces the disabled state. On sensitive content the action stays enabled and first opens a warning that sensitive content is being copied into an AI tool; only its confirm button composes the export through the explicit opt-in `ArticleMarkdownExport::handleAfterSensitiveWarning()` and opens the preview. Before that click the export text is in neither the page HTML nor the component state, and a forged Livewire call that skips the click yields nothing. `ArticleMarkdownExport::handle()` stays fail-closed. Sharing is unchanged.
- **D-18:** A Partner or guest never reaches the export: the action and class are Admin only and declared in the Partner permission matrix. A request that targets a missing article returns 404; for a Partner everything is 404 (existence is not revealed) (**owner-resolved 2026-11-29: 404 on every Partner request on the export path, including the Livewire mount and the view screens**).
  - **Note (2026-12-03, quick 261203-n0y):** unchanged; the warning, the confirm step and the preview are on the export path, so a Partner and a guest get 404 there too.

### Partner audit (SHARE-04)
- **D-19:** The Partner audit gains knowledge canaries for every visibility state: shared, unshared, sensitive, incident, sub-page, retrospective, archived, another client's article, an article linked to an invisible project, and an image of each. Each canary is checked on every screen, route, search, image and Livewire component, plus the matrix declarations for every new page, action and component in the same pull request.

### Claude's Discretion
- Table-free implementation details: names of the Action, scope and exporter classes, the Czech wording, icons and tooltip texts, the YAML escaping helper, how the Partner resource is registered with `#[AccessRule]`, the exact empty-state copy, and the notification wording for automatic withdrawal.
- How the withdrawal in D-04 is hooked (inside the existing Actions that change client link, kind or sensitive, versus a model event), as long as it is one transaction and covered by a test.

</decisions>

<canonical_refs>
## Canonical References

**Downstream agents MUST read these before planning or implementing.**

### Requirements and roadmap
- `.planning/ROADMAP.md` §Phase 23 — goal and success criteria (criterion 5 is amended by D-17)
- `.planning/REQUIREMENTS.md` — SHARE-01..04, SEC-04, AI-01, AI-02

### Prior phase decisions
- `.planning/phases/18-knowledge-articles-and-secret-guard/` — Partner fail-closed seam, `client_visible` column and CHECK
- `.planning/phases/20-image-attachments/20-CONTEXT.md` — D-10 to D-14 (authorised image route, headers, authorisation follows the article)
- `.planning/phases/21-incidents-and-retrospectives/21-CONTEXT.md` — D-19 (Admin only, matrix declarations)
- `.planning/phases/22-knowledge-search/22-CONTEXT.md` — D-17 (one shared scope for listings and search)

### Code patterns
- `app/Domain/Shared/Auth/PartnerScope.php` and `PartnerIsolated` — fail-closed Partner scope
- `app/Domain/Projects/Models/Project.php` — `constrainForPartner` for project visibility
- `app/Filament/Resources/TaskResource/Pages/ViewTask.php` — `copyMarkdownAction` pattern
- `database/migrations/2026_11_25_000100_create_knowledge_articles_table.php` — `client_visible`, `sensitive` and the CHECK constraints
- `.planning/codebase/ARCHITECTURE.md`, `CONVENTIONS.md`, `TESTING.md`

</canonical_refs>

<code_context>
## Existing Code Insights

### Reusable Assets
- `KnowledgeArticle` (`app/Domain/Knowledge/Models/KnowledgeArticle.php`): already has `client_id`, `project_id`, `client_visible`, `sensitive`; currently `DeniesPartners` and closed to Partners.
- `app/Filament/Partner/Resources/`: Partner project, task and invoice resources as the template for a Partner knowledge resource.
- `KnowledgeMarkdown` renderer and the image route from Phase 20 serve Partner reads unchanged apart from authorisation.
- `ViewTask::copyMarkdownAction` is the template for the AI copy modal.

### Established Patterns
- Default-deny policies extending `KokpitPolicy`; every Resource, Page and Livewire component carries `#[AccessRule]` and is declared in the Partner permission matrix.
- All content writes go through Knowledge Actions with `forceFill`; nothing is mass assignable.
- Activity log records metadata only, never titles or bodies.
- Fictional data only in tests and fixtures; `KnowledgeFixtures` and the Partner audit canaries are the place to extend.

### Integration Points
- `KnowledgeArticle::constrainForPartner` and the Partner policy abilities for the new scope.
- The Phase 20 attachment route authorisation.
- The Actions that change client link, kind or sensitive (for the automatic withdrawal).
- Partner navigation and the permission matrix.

</code_context>

<specifics>
## Specific Ideas

- Copy as Markdown for AI should behave exactly like the existing task-detail copy action (modal preview plus copy button), per the user's request.

</specifics>

<deferred>
## Deferred Ideas

- Download of the export as a `.md` file and a dedicated export route (possible base for later integrations).
- A published-version model for sharing (Partner sees a frozen version until re-shared).
- Notifying the client when an article is shared.
- Partner search or filtering beyond the title filter.

</deferred>

---

*Phase: 23-client-sharing-and-ai-export*
*Context gathered: 2026-11-29*
