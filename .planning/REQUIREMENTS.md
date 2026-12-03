# Requirements: Kokpit v1.1 Knowledge Center

**Defined:** 2026-11-25
**Core Value:** Tracked time turns into an issued, payable invoice in one pass, with no unbilled time or unpaid invoice ever slipping through unnoticed.
**Milestone goal:** A company "second brain" inside Kokpit: general and project/client knowledge, organised in folders and tags, versioned, full-text searchable and stored in a form that AI tools can read.

## v1.1 Requirements

### Knowledge articles (KB)

- [x] **KB-01**: Admin can create an article with a title and a body written in Markdown
- [x] **KB-02**: Every article has its own view screen and its own edit screen
- [x] **KB-03**: The body renders safely (tables, task lists, links, highlighted code; raw HTML is escaped, unsafe links are dropped)
- [x] **KB-04**: A callout written as `> [!NOTE]` renders as a highlighted block
- [x] **KB-05**: Every code block has a Copy button
- [x] **KB-06**: The editor offers a server-rendered preview
- [x] **KB-07**: Admin can archive and restore an article
- [x] **KB-08**: A concurrent edit never overwrites another change silently (a stale save is rejected, not merged)

### Organisation (ORG)

- [x] **ORG-01**: Admin manages a folder tree (create, rename, move; depth is capped, cycles are impossible)
- [x] **ORG-02**: A non-empty folder cannot be deleted
- [x] **ORG-03**: Articles are filed in folders and tagged with a dedicated tag type separate from client tags
- [x] **ORG-04**: An article can be linked to a client and/or a project; client and project pages show a Knowledge tab

### Versions (VER)

- [x] **VER-01**: Every content change creates an immutable version (gap-free numbering, no version for a save without changes)
- [x] **VER-02**: Admin can see the version history and view an earlier version
- [x] **VER-03**: Restoring creates a new version and passes the secret guard again
- [x] **VER-04**: Admin can see the difference between two versions
- [x] **VER-05**: Admin can redact a secret that reached a stored version

### Secret guard (SEC)

- [x] **SEC-01**: Every save and every restore scans the content for secrets; the message names the rule and the line, never the value
- [x] **SEC-02**: Unambiguous secrets block the save; ambiguous findings need acknowledgment and mark the article sensitive
- [x] **SEC-03**: An override applies to one save only and is logged without the content
- [x] **SEC-04**: A sensitive article cannot be shared with a client and is excluded from exports
  - **Amendment (2026-12-03, owner decision on Phase 23 review WR-04, quick 261203-n0y):** sensitive content is a sensitive article or incident and every sub-page of a sensitive incident. It is never shared with a client. Every export refuses it by default; the Admin alone can copy it for AI through Copy as Markdown for AI in the panel after confirming a warning. Over MCP a request that names it by id gets a fixed Czech message that explains this panel path and reveals no field.

### Images (IMG)

- [x] **IMG-01**: Only images (PNG, JPEG, WebP, GIF) can be attached; SVG is rejected
- [x] **IMG-02**: Images are stored privately, re-encoded without EXIF and delivered only through an authorised route
- [x] **IMG-03**: Orphaned images are cleaned up, respecting references from stored versions

### Search (SRCH)

- [x] **SRCH-01**: A dedicated knowledge search page exists, separate from the Filament global search
- [x] **SRCH-02**: Search ignores diacritics and case, supports prefix matching and ranks titles above body text
- [x] **SRCH-03**: Results show snippets and filters (kind, tag, folder, client, project) and respect the viewer's visibility
- [x] **SRCH-04**: Search also finds incident sub-pages and the content of code, paths and commands

### Incidents (INC)

- [x] **INC-01**: Admin can create an incident with metadata (time with timezone, severity, status, affected system)
- [x] **INC-02**: An incident records causes (hypothesis, confirmed, ruled out), a timeline, actions taken and follow-ups with due date and status
- [x] **INC-03**: An incident has sub-pages (overview, report, changes, runbook, monitoring, tasks) that are hidden from listings but searchable
- [x] **INC-04**: Incidents get a number `INC-NNNN` from the existing number sequences
- [x] **INC-05**: A follow-up can create a Kokpit task one way
- [x] **INC-06**: Only Admin can see incidents

### Retrospectives (RETRO)

- [x] **RETRO-01**: A project has a Create retrospective button; at most one live retrospective exists per project (the button opens the existing one)
- [x] **RETRO-02**: A retrospective has fixed sections: description and output, what went well, what we learned, what to do better
- [x] **RETRO-03**: A time overview (worked, billed, unbilled, estimate vs actual) is built from tracked time, visible to Admin only, without rates or prices, kept out of the Markdown body, with a Refresh action
- [x] **RETRO-04**: Only Admin can see retrospectives

### Client sharing (SHARE)

- [x] **SHARE-01**: Admin can share a general article with its client through a switch (only for an article linked to a client; confirmation dialog)
- [x] **SHARE-02**: Partner sees only shared articles of their own client, read-only, as a flat list without folders, tags or versions
- [x] **SHARE-03**: An article linked to a project is visible to Partner only when the project is visible to the client too
- [x] **SHARE-04**: Partner never sees sensitive articles, incidents, retrospectives, version history or another client's data (proven by the Partner audit)

### Navigation and AI (NAV, AI)

- [x] **NAV-01**: The left menu has a Knowledge group with General knowledge, Incidents and Retrospectives
- [x] **AI-01**: Every article has a canonical AI-readable export (YAML front matter plus the original Markdown)
- [x] **AI-02**: A Copy as Markdown for AI action exists

### MCP server (MCP)

Children of the v2 line API-01 (REST API and MCP access to knowledge): Phase 24 delivers the MCP half in v1.1, the REST half stays in v2.

- [x] **MCP-01**: A remote HTTP MCP endpoint `/mcp` answers only an OAuth 2.1 access token (Laravel Passport, scope `mcp:use`) of an active Admin who approved the client on the consent screen; a guest, malformed, revoked, expired, Sanctum, deactivated-Admin or Partner token gets 401, and a token without the scope 403; an approved connection gets all four tool areas (`knowledge:read`, `knowledge:write`, `crm:read`, `crm:write`); dynamic client registration is limited to loopback and the configured redirect domains; reads and writes are rate limited per connection by the existing read and write limiters
- [x] **MCP-02**: An Admin's MCP client can search knowledge (query and kind, tag, folder, client and project filters, pages of 20 with a plain snippet), list recent knowledge, list the folder tree and the knowledge tags with counts of visible articles only, and read an article of any kind as the canonical export with its version and redaction number (an incident hub also with its causes, timeline, actions and follow-ups as structured rows); sensitive and archived articles and sub-pages of sensitive or archived hubs are never returned, counted or snippeted and answer not found
  - **Amendment (2026-12-03, quick 261203-n0y):** search, lists and counts still never include sensitive content, but get_article on the id of live sensitive content answers the fixed Czech sensitive message instead of not found; archived, unknown and malformed ids keep not found.
- [x] **MCP-03**: An Admin's MCP client can create and update general articles, incident hubs with their causes, timeline, actions and follow-ups (rows created with the hub, and added, changed and removed on an existing hub), incident sub-pages and retrospectives through SaveArticle and the existing incident and retrospective Actions; a stale version or redaction number, any secret-guard finding (ambiguous included) and invalid input are refused with a Czech message naming no value; sensitive can be set but never cleared; client sharing is never set or shown; creates are idempotent by key
- [x] **MCP-04**: An Admin's MCP client can create knowledge tags (unique ignoring case and diacritics, a duplicate returns the existing tag) and attach or detach them through article create and update on general articles and incident hubs; client tags are never listed, created or attached
- [x] **MCP-05**: An Admin's MCP client can list and read clients, projects and tasks with exactly the fields of the REST lookups (get_task also returns the task description as plain text and its fingerprint for update_task, owner decision on review WR-04; a non-empty description is marked as untrusted data, owner decision on the later review WR-02), filtered by name, client, project and status; archived clients and projects and their tasks are not returned; malformed and unknown references give the same Czech not-found
- [x] **MCP-06**: An Admin's MCP client can create and update tasks and add comments through CreateTask, UpdateTask and AddTaskComment; comments are always internal; task creates and comments are idempotent by key; billing values and the board-hidden flag are never reachable
- [x] **MCP-07**: Every MCP write is logged in the activity log with the source `mcp`, the approving Admin as causer and the OAuth client id of the connection, metadata only (never a title, body, tag name or comment text); tool errors are Czech and never contain a sensitive value or reveal a hidden article
  - **Amendment (2026-12-03, quick 261203-n0y):** the sensitive message is the one deliberate exception to not revealing a hidden article: it confirms only that the named id is live sensitive content and names no title, body, incident number or other field.
- [x] **MCP-08**: The MCP endpoint and every tool are declared Admin-only in the Partner permission matrix and proven by forged-token, missing-scope, sensitive, archived and other-client canary tests; the Partner audit stays green

## v2 Requirements

Deferred to a future release.

- **API-01**: REST API and MCP access to knowledge (next milestone; the MCP half is delivered in v1.1 by Phase 24 as MCP-01 to MCP-08, the REST half stays here)
- **SRCH-05**: Semantic search with embeddings; Czech stemming; typo tolerance
- **KB-09**: Backlinks and `[[wiki links]]`
- **INC-07**: Client-facing incident summaries; overdue follow-up dashboard widget
- **KB-10**: Markdown ZIP export; starter templates

## Out of Scope

| Feature | Reason |
|---------|--------|
| Real-time co-editing | High complexity; optimistic locking is enough for one admin |
| WYSIWYG or block editor | Would store HTML or JSON as source; Markdown must stay canonical |
| Attachments other than images | Text always lives inside the article |
| Secrets vault | Out of product focus; the guard only prevents leaks |
| Folder-level permissions | Visibility is per article, never inherited |
| Public share links | Partner access goes through the panel only |
| Sharing incidents and retrospectives with clients | Time and internal details must not reach a Partner |
| "Person at fault" field | Blameless post-mortems |
| Profitability figures in retrospectives | Finance stays outside the Partner-visible and text content |
| Server-side autosave drafts | Adds a draft store that the secret guard would also have to cover |
| Importing external wiki content | Real data must never enter the public repository |

## Traceability

Which phases cover which requirements. Updated during roadmap creation.

| Requirement | Phase | Status |
|-------------|-------|--------|
| KB-01 | Phase 18 | Complete |
| KB-02 | Phase 18 | Complete |
| KB-03 | Phase 18 | Complete |
| KB-04 | Phase 18 | Complete |
| KB-05 | Phase 18 | Complete |
| KB-06 | Phase 18 | Complete |
| KB-07 | Phase 18 | Complete |
| KB-08 | Phase 18 | Complete |
| ORG-01 | Phase 19 | Complete |
| ORG-02 | Phase 19 | Complete |
| ORG-03 | Phase 19 | Complete |
| ORG-04 | Phase 19 | Complete |
| VER-01 | Phase 18 | Complete |
| VER-02 | Phase 19 | Complete |
| VER-03 | Phase 19 | Complete |
| VER-04 | Phase 19 | Complete |
| VER-05 | Phase 19 | Complete |
| SEC-01 | Phase 18 | Complete |
| SEC-02 | Phase 18 | Complete |
| SEC-03 | Phase 18 | Complete |
| SEC-04 | Phase 23 | Complete |
| IMG-01 | Phase 20 | Complete |
| IMG-02 | Phase 20 | Complete |
| IMG-03 | Phase 20 | Complete |
| SRCH-01 | Phase 22 | Complete |
| SRCH-02 | Phase 22 | Complete |
| SRCH-03 | Phase 22 | Complete |
| SRCH-04 | Phase 22 | Complete |
| INC-01 | Phase 21 | Complete |
| INC-02 | Phase 21 | Complete |
| INC-03 | Phase 21 | Complete |
| INC-04 | Phase 21 | Complete |
| INC-05 | Phase 21 | Complete |
| INC-06 | Phase 21 | Complete |
| RETRO-01 | Phase 21 | Complete |
| RETRO-02 | Phase 21 | Complete |
| RETRO-03 | Phase 21 | Complete |
| RETRO-04 | Phase 21 | Complete |
| SHARE-01 | Phase 23 | Complete |
| SHARE-02 | Phase 23 | Complete |
| SHARE-03 | Phase 23 | Complete |
| SHARE-04 | Phase 23 | Complete |
| NAV-01 | Phase 21 | Complete |
| AI-01 | Phase 23 | Complete |
| AI-02 | Phase 23 | Complete |
| MCP-01 | Phase 24 | Complete |
| MCP-02 | Phase 24 | Complete |
| MCP-03 | Phase 24 | Complete |
| MCP-04 | Phase 24 | Complete |
| MCP-05 | Phase 24 | Complete |
| MCP-06 | Phase 24 | Complete |
| MCP-07 | Phase 24 | Complete |
| MCP-08 | Phase 24 | Complete |

**Coverage:**
- v1.1 requirements: 53 total
- Mapped to phases: 53
- Unmapped: 0 ✓

**Per phase:** Phase 18: 12, Phase 19: 8, Phase 20: 3, Phase 21: 11, Phase 22: 4, Phase 23: 7, Phase 24: 8

Cross-phase clauses (traced once, proven again later; see ROADMAP.md mapping notes): the restore clause of SEC-01 is proven by VER-03 in Phase 19, the "searchable" clause of INC-03 by SRCH-04 in Phase 22, and Partner fail-closed behaviour is kept from Phase 18 on and proven in full by SHARE-04 in Phase 23.

---
*Requirements defined: 2026-11-25*
*Last updated: 2026-12-02 after Phase 24 planning (MCP-01 to MCP-08 added as children of API-01)*
