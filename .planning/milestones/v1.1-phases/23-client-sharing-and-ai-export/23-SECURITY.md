---
phase: "23"
slug: "client-sharing-and-ai-export"
status: verified
threats_open: 0
asvs_level: 1
created: "2026-12-03"
---

# Phase 23 — Security

> Per-phase security contract: threat register, accepted risks, and audit trail.

---

## Trust Boundaries

| Boundary | Description |
|----------|-------------|
| Partner session -> Eloquent queries of knowledge_articles and knowledge_article_images | every Partner read crosses the global PartnerScope; the scope is the only filter |
| browser -> /admin/knowledge/attachments/{uuid} | the uuid and the If-None-Match header are client-controlled |
| Livewire rehydration -> policy view | a model restored from its key carries no global scope |
| audit harness -> production seam | the harness is the proof of SHARE-04; a wrong declaration would pass a leak |
| translation strings -> Partner screens | Partner-facing copy can reveal why something is absent |
| browser -> /livewire/update (header action mount and call) | the endpoint is public; any signed-in user can post a mount of shareWithClient |
| ShareArticle -> knowledge_articles row | the write must hold the eligibility on the stored row, not on the rendered one |
| Admin edit, restore and incident screens -> knowledge_articles row | any write of sensitive or client_id must end the sharing atomically |
| new application code -> client_visible | a writer added later must be reviewed |
| browser -> /admin/my-knowledge and /admin/my-knowledge/{record} | the record id, the filter value and the page number are client-controlled |
| browser -> /livewire/update of the two pages | a hydrated record carries no global scope |
| exception handler -> error view | an exception may carry anything |
| Partner session -> panel navigation | the menu must not expose an Admin knowledge entry |
| browser -> /livewire/update (mount of copyMarkdownForAi) | public endpoint; any signed-in user can post a mount for any record id |
| ArticleMarkdownExport -> knowledge_articles | the class decides authorisation and sensitivity on the row it exports |
| article text -> YAML front matter | titles, names and the affected system are free text |
| composer.json and composer.lock | a dependency change enters the production build |
| browser -> the four Admin view screens | the record id is client-controlled; a non-Admin must learn nothing |
| browser -> /livewire/update of the four view page components | public endpoint; a replayed or forged snapshot can target a page and mount an action |
| Partner A session -> every panel route, Livewire component, search and domain Action | the whole surface the phase opened or touched |
| schema migrations -> Partner-readable rows | a new column of a shared row is readable by the Partner |
| browser -> the incident, sub-page and retrospective view screens | the record id is client-controlled; a non-Admin must learn nothing |
| test suite -> the narrowed Admin-only rule | a test left on the old status or dropping a no-text assertion would hide a regression |

---

## Threat Register

| Threat ID | Category | Component | Severity | Disposition | Mitigation | Status |
|-----------|----------|-----------|----------|-------------|------------|--------|
| T-23-01 | Information disclosure | KnowledgeArticle::constrainForPartner (another client's, unshared, sensitive, non-general or archived article) | high | mitigate | one scope with client, flag, kind general, not sensitive, deleted_at null, scoped project subquery and client EXISTS, every column table-qualified; Isolation tests per state (Task 2) | closed |
| T-23-02 | Information disclosure | withTrashed() in the image controller and model restoration by Livewire bypassing scopes | high | mitigate | `deleted_at IS NULL` inside the Partner scope; policy view re-asks `KnowledgeArticle::query()->whereKey()->exists()` (PD-23-8); tests for withTrashed, onlyTrashed and the withdrawn-after-load instance | closed |
| T-23-03 | Information disclosure | existence oracle through 403 against 404 on the image route | medium | mitigate | a failed article check aborts 404; scoped image lookup gives 404; only accounts without a client or role keep the 403 of step 1; 304 only after authorisation; tests with the right ETag on hidden images | closed |
| T-23-04 | Elevation of privilege | Partner abilities beyond view (create, update, delete, restore, forceDelete, replicate, share, export) | high | mitigate | KokpitPolicy default deny, explicit share and export returning false, Admin through before(); ability matrix test as Partner and Admin | closed |
| T-23-05 | Information disclosure | pending image or an image of another article through the image scope | medium | mitigate | image scope `whereIn(article_id, KnowledgeArticle::query()->select(...))`, NULL never matches; tests for the pending, foreign and hidden images | closed |
| T-23-06 | Information disclosure | PartnerMatrix and the PartnerActionsTest scene passing vacuously (a state without a record, a declaration the Admin cannot take) | medium | mitigate | the existing "builds every declared record state" and Admin-control assertions run over the new rows; own_hidden and foreign are real rows of other states | closed |
| T-23-07 | Information disclosure | channel cells declared not applicable or none where a Partner now reads rows | medium | mitigate | article UI, image UI and image downloads declared foreign (applicable), so ChannelMatrixTest searches every Partner channel for client B's needles | closed |
| T-23-08 | Information disclosure | Partner copy naming the reason of absence or internal state | low | mitigate | the partner group holds no word for version, folder, tag, kind, author or sensitivity; pinned and checked in 23-09 | closed |
| T-23-09 | Information disclosure | ShareArticle racing a mark-sensitive save (shared and sensitive at once) | high | mitigate | both writes lock the same row; ShareArticle rechecks `canBeShared()` on the locked row and throws SharingNotAllowed; the CHECK `NOT (client_visible AND sensitive)` refuses any other writer; sequenced race test | closed |
| T-23-10 | Elevation of privilege | forged Livewire mount or call of shareWithClient or stopSharing by a Partner | high | mitigate | the Admin-only resource refuses the page and its component for a Partner before any lookup (AccessRule; 403 until 23-08 makes the view screen answer 404, D-18); `visible()` needs `static::canAccess()`; both Actions authorise `share` (false for every Partner); domain tests as Partner, Partner without a client and user without a role | closed |
| T-23-11 | Repudiation | sharing changes without an audit trail | low | mitigate | the model allowlist logs `client_visible` (one metadata row per change, no title or body); asserted in ShareArticleTest | closed |
| T-23-12 | Information disclosure | notifications or the activity row carrying the title or the client | low | mitigate | only the two modal descriptions name the client; notification texts are fixed strings; activity properties asserted free of title and body | closed |
| T-23-13 | Information disclosure | an article that became sensitive or moved to another client staying shared | high | mitigate | saving hook on every write of an existing shared row; same UPDATE as the change; tests for every branch of SaveArticle, the restore and a writer outside it; Partner read after a client change asserted empty | closed |
| T-23-14 | Tampering | a new writer of client_visible bypassing the reviewed Actions | medium | mitigate | KnowledgeSeamTest reviewed-writer rule for files that name the article model, with a self-test | closed |
| T-23-15 | Denial of service | a CHECK violation surfacing as a raw database error on save | low | mitigate | the hook flips the flag before the UPDATE; tests assert no QueryException and the stored state | closed |
| T-23-16 | Information disclosure | Partner list and detail reaching another client's, a hidden or a withdrawn article (IDOR by id, open tab after withdrawal) | high | mitigate | the resource uses the scoped model only; route binding through the scoped query gives 404; `authorizeAccess()` aborts 404 on mount and every hydrate through the policy that re-asks the scope; tests per state and the withdrawal case | closed |
| T-23-17 | Information disclosure | list query or Livewire snapshot carrying the body or undeclared fields | medium | mitigate | explicit select without body_md; infolist of View components only and an empty form fill; PartnerMatrix field surfaces checked at runtime by PartnerActionsTest | closed |
| T-23-18 | Tampering | stored XSS through a shared body or title on the Partner detail | high | mitigate | the one KnowledgeMarkdown renderer and sanitiser, `{{ }}` only (raw-echo Arch test over the views directory), escaped heading span; hostile corpus test against the Admin rendering | closed |
| T-23-19 | Information disclosure | the 5xx page printing exception, URL or id detail | medium | mitigate | standalone view reading no handler variable, `{{ }}` only; test with app.debug false asserting the message, the class and the path are absent | closed |
| T-23-20 | Information disclosure | a count side channel (navigation badge, count text) | low | mitigate | no badge method, no count text; asserted on the one-row case | closed |
| T-23-21 | Information disclosure | a sensitive article exported through a forged mount or a race after render | high | mitigate | disabled action cannot be mounted; the exporter checks `sensitive` on the same row that supplies the body and throws SensitiveArticleNotExportable; fillForm catches it, notifies and halts; tests for the disabled mount, the race and the absence of the export text in HTML and state | closed |
| T-23-22 | Elevation of privilege | a Partner, an account without a client or role, or a guest reaching the export | high | mitigate | fillForm re-checks `canAccess()` and aborts 404; the Admin-only view screens refuse them before any lookup (404 from 23-08 on, D-18); the exporter answers every non-Admin not found through the `export` ability, checked before the sensitivity so no non-Admin meets the 403 of SensitiveArticleNotExportable (PD-23-7); tests per account and the line-order gate | closed |
| T-23-23 | Tampering | YAML injection or front-matter break-out through a title, a client or project name or the affected system | medium | mitigate | `Yaml::dump()` with no literal-block flag; round-trip test over the hostile list with Czech text and the line-separator characters | closed |
| T-23-24 | Information disclosure | internal ids, the share or sensitive flag, search columns or image URLs in the export | medium | mitigate | fixed key list with article_id as the one id; body appended as stored (references only); test asserts every excluded string and id is absent | closed |
| T-23-25 | Information disclosure | a knowledge visibility state leaking through a surface no earlier test covers | high | mitigate | one canary per D-19 state and an image of each, for both clients; the Audit walk over queries, pages, detail URLs, images, Livewire components, global and knowledge search, history and forged calls; Admin control for non-vacuity | closed |
| T-23-26 | Information disclosure | a new column of knowledge_articles or knowledge_article_images readable by a Partner without review | medium | mitigate | pinned column lists with a review message | closed |
| T-23-27 | Repudiation | the roadmap criterion and the built behaviour disagreeing at verification | low | mitigate | criterion 5 amended to the D-17 wording in this plan | closed |
| T-23-28 | Information disclosure | a Partner menu that again lists an Admin knowledge group or entry | low | mitigate | the rewritten navigation tests assert one ungrouped Znalosti item and none of Obecné znalosti, Incidenty, Retrospektivy and Hledání for a Partner | closed |
| T-23-29 | Information disclosure | a non-Admin telling articles apart, or reaching the export, through the view screens or a Livewire request to them | high | mitigate | `mount()` and `hydrate()` of ViewKnowledgeArticle abort 404 for every non-Admin before any lookup and before any action body, inherited by the three subclasses; tests for GET, Livewire mount, replayed snapshot and the copy-action mount with no `article_id:` line in the response | closed |
| T-23-30 | Repudiation | the Partner audit silently accepting a changed refusal status | medium | mitigate | the route walk names the four routes that answer 404 and keeps 403 for every other Admin-only record route, with a guard on the route names; the access matrix states the one 404 class | closed |
| T-23-31 | Tampering | composer constraint promotion of symfony/yaml | low | mitigate | already locked at v8.1.11 (MIT) and already a production package in the lock; the lock-diff guard allows only the content hash to change; `composer check-licenses` after the merge; no new package, so no human-verify install checkpoint | closed |
| T-23-32 | Repudiation | the incident and retrospective screen tests silently accepting a changed refusal status or losing a no-text assertion | medium | mitigate | each view entry is split off to an explicit 404, every other entry keeps an explicit 403, every no-text assertion and every Admin positive is kept, the case counts are guarded; the refusal itself is T-23-29 of 23-08 | closed |
| T-23-SC | Tampering | package installs | low | accept | this plan installs no package | closed |

Verification depth: ASVS L1. Mitigations were checked by search in the implementation and tests; the knowledge and Partner tests passed (3598 tests).

---

## Accepted Risks Log

| Risk ID | Threat Ref | Rationale | Accepted By | Date |
|---------|------------|-----------|-------------|------|
| R-23-01 | T-23-SC | No new package is installed by the phase | Plan-time disposition | 2026-12-03 |

---

## Security Audit Trail

| Audit Date | Threats Total | Closed | Open | Run By |
|------------|---------------|--------|------|--------|
| 2026-12-03 | 33 | 33 | 0 | gsd-secure-phase |

---

## Sign-Off

- [x] All threats have a disposition (mitigate / accept / transfer)
- [x] Accepted risks documented in Accepted Risks Log
- [x] `threats_open: 0` confirmed
- [x] `status: verified` set in frontmatter

**Approval:** verified 2026-12-03
