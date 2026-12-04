---
phase: "24"
slug: "knowledge-center-mcp-server"
status: verified
threats_open: 0
asvs_level: 1
created: "2026-12-03"
---

# Phase 24 — Security

> Threat register, accepted risks and audit trail. IDs without a prefix in the quick tables are T-<quick id>-NN.
> In the register, `K/` = `app/Mcp/Tools/Knowledge/`, `C/` = `app/Mcp/Tools/Crm/`, `S/` = `app/Mcp/Support/`,
> `D/` = `app/Domain/`, `Mw/` = `app/Http/Middleware/`, `tf/` = `tests/Feature/Mcp/`. "sup" means superseded: the
> current replacement was verified.

---

## Threat Register

Path legend: `K/` = `app/Mcp/Tools/Knowledge/`, `C/` = `app/Mcp/Tools/Crm/`, `S/` = `app/Mcp/Support/`, `D/` = `app/Domain/`, `Mw/` = `app/Http/Middleware/`, `tf/` = `tests/Feature/Mcp/`. Paths are repo-relative so they can go into the public SECURITY.md.

"sup" means superseded: the current replacement was verified. Test evidence means the test exists (grep); I ran no tests.

### Phase 24 plans

| threat_id | category | component | sev | disposition | status | evidence |
|---|---|---|---|---|---|---|
| T-24-01 | Spoofing/EoP | /mcp credentials | high | mitigate | CLOSED (sup ueo) | `auth:mcp` replaces Sanctum, `routes/ai.php:82-84`; active Admin only, `D/Identity/Auth/ActiveAdminUserProvider.php:19,39`; JSON 401, `bootstrap/app.php:76-77`; Passport guard checks token validity and active client |
| T-24-02 | EoP | tool without its ability | high | mitigate | CLOSED (sup ueo) | `S/KokpitTool.php:46,56,83-85`; `D/Identity/OAuth/McpConnection.php:62`; scope gate `routes/ai.php:84`; per-ability tokens no longer exist (L-3) |
| T-24-03 | Info disclosure | get_article hidden text | high | mitigate | CLOSED | `S/ArticleReader.php:37-48`; check before and after export, `K/GetArticleTool.php:71,77,80`; exporter now also fail-closed |
| T-24-04 | Info disclosure | existence oracle | medium | mitigate | CLOSED (sup n0y) | `S/ToolErrors.php:35-39,72`; unknown, malformed, archived share one text; the distinct sensitive text is accepted as T-261203-n0y-06 |
| T-24-05 | DoS | unthrottled calls | medium | mitigate | CLOSED (sup ueo) | `routes/ai.php:86`; `Mw/ThrottleMcpCalls.php:45`; bucket per connection, `McpConnection.php:70` |
| T-24-06 | Tampering | instructions in article text | low | accept | CLOSED (accepted) | `K/GetArticleTool.php:38`; `app/Mcp/Servers/KokpitServer.php:41` |
| T-24-SC (24-01) | Tampering | laravel/mcp install | high | mitigate | CLOSED | owner checkpoint, `24-01-SUMMARY.md:53`; commit 158c3039 adds only laravel/mcp (MIT); license gate run today: 239 packages pass; CI `.github/workflows/hygiene.yml:289` |
| T-24-07 | EoP | tool under wrong ability | high | mitigate | CLOSED (sup ueo) | registries `KokpitServer.php:58`; `tf/McpServerTest.php:84`; the single-ability token walk is replaced by the grant check |
| T-24-08 | Info disclosure | sub-page of hidden hub | high | mitigate | CLOSED | `S/ArticleReader.php:40-48` |
| T-24-09 | DoS | oversized answers | medium | mitigate | CLOSED | `config/kokpit.php:201`; `K/GetArticleTool.php:87` |
| T-24-10 | Repudiation/EoP | route missing from Partner matrix | medium | mitigate | CLOSED | `tests/Support/PartnerMatrix.php:935-940`; `tf/McpServerTest.php:157` |
| T-24-SC (24-02..15) | Tampering | no installs (14 plan rows) | low | accept | CLOSED (accepted) | in phase 24 only 24-01 and ueo add packages (git log of composer files); other dependency commits are maintenance |
| T-24-11 | Info disclosure | search hits, snippets, totals | high | mitigate | CLOSED | `K/SearchKnowledgeTool.php:74`; `K/ListRecentTool.php:64`; snippets use the same builder, `D/Knowledge/Queries/SearchHeadlines.php:67,121,270` |
| T-24-12 | Info disclosure | folder and tag counts | medium | mitigate | CLOSED | `K/ListFoldersAndTagsTool.php:50,54` |
| T-24-13 | Tampering/DoS | forged filters, huge input | medium | mitigate | CLOSED | `K/SearchKnowledgeTool.php:66`; `D/Knowledge/Queries/SearchQuery.php:28-32`; `KnowledgeSearch.php:73,114-116` |
| T-24-14 | Info disclosure | client tags | low | mitigate | CLOSED | `D/Knowledge/Queries/KnowledgeTagCounts.php:42` |
| T-24-15 | Info disclosure | secret written to knowledge | high | mitigate | CLOSED | `K/CreateArticleTool.php:67` (`acknowledge: false`); `D/Knowledge/Actions/SaveArticle.php:140,438` |
| T-24-16 | EoP | share flag, clearing sensitive | high | mitigate | CLOSED | `S/ArticleWriteInput.php:409-415`; no `client_visible` anywhere in `app/Mcp` |
| T-24-17 | Repudiation | MCP writes indistinct | medium | mitigate | CLOSED (sup ueo) | `routes/ai.php:85`; `D/Audit/KokpitLogActivityAction.php:35-49` (`oauth_client_id` replaces token_id); CHECK migration `2026_12_02_000100:18` |
| T-24-18 | Info disclosure | title or body in activity | medium | mitigate | CLOSED | allowlist without title or body, `D/Knowledge/Models/KnowledgeArticle.php:94` |
| T-24-19 | Tampering | duplicate or foreign replay | medium | mitigate | CLOSED (sup ueo) | `S/IdempotentToolCall.php:72-79`; owner is client plus user |
| T-24-20 | DoS | writes counted as reads | medium | mitigate | CLOSED | `Mw/ThrottleMcpCalls.php:45-65` |
| T-24-21 | Info disclosure | rates, finance, contacts via CRM | high | mitigate | CLOSED | REST resources only: `C/ListClientsTool.php:71`, `GetClientTool.php:64`, `ListProjectsTool.php:99`, `GetProjectTool.php:63`, `ListTasksTool.php:102`, `GetTaskTool.php:76`; get_task description is the T-24-62 exception |
| T-24-22 | EoP | knowledge-only token reads CRM, or reverse | high | mitigate | CLOSED (sup ueo) | `ApiAbility::CrmRead` on every CRM read tool plus `KokpitTool.php:83-85`; no partial-grant credential can reach /mcp; per-area separation removed by owner decision L-3 |
| T-24-23 | Info disclosure | archived or unknown oracle | low | mitigate | CLOSED | `D/Api/ReferenceResolver.php:89,97,113` |
| T-24-24 | DoS/Tampering | wildcard or oversized filters | low | mitigate | CLOSED | `S/LookupPage.php:63`; `config/kokpit.php:202` |
| T-24-25 | Tampering | lost update | high | mitigate | CLOSED | `S/ArticleWriteInput.php:187-188`; `K/UpdateArticleTool.php:93-95` |
| T-24-26 | Info disclosure/Tampering | update or probe hidden article | high | mitigate | CLOSED (sup n0y) | `K/UpdateArticleTool.php:80`; sensitive text accepted (n0y-06); race accepted (n0y-10) |
| T-24-27 | EoP | clear sensitive, share flag | high | mitigate | CLOSED | `S/ArticleWriteInput.php:218-226` |
| T-24-28 | Info disclosure | secret via update or section | high | mitigate | CLOSED | `K/UpdateArticleTool.php:95`; `SaveArticle.php:246` |
| T-24-29 | Tampering | fields on wrong kind | medium | mitigate | CLOSED | `S/ArticleWriteInput.php:265` |
| T-24-30 | Tampering | duplicate or cross-type tags | low | mitigate | CLOSED | `D/Knowledge/Actions/CreateKnowledgeTag.php:66,116`; `ArticleWriteInput.php:368-369,401` |
| T-24-31 | EoP/Tampering | mass assignment in update_task | high | mitigate | CLOSED | `C/UpdateTaskTool.php:60,144`; no billing, note or board keys in `app/Mcp` |
| T-24-32 | Info disclosure | comment reaches Partner | high | mitigate | CLOSED | `C/AddTaskCommentTool.php:86`; `D/Tasks/Actions/AddTaskComment.php:50` |
| T-24-33 | XSS | markup in task text | medium | mitigate | CLOSED | `S/PlainTextToHtml.php:34`; `D/Tasks/TaskInput.php:55`; `AddTaskComment.php:75` |
| T-24-34 | Tampering | duplicate task or comment, number gaps | medium | mitigate | CLOSED | `C/CreateTaskTool.php:146`; `AddTaskCommentTool.php:85`; `D/Tasks/Actions/CreateTask.php:124,128` |
| T-24-35 | Repudiation | task changes unattributed | low | mitigate | CLOSED (sup ueo) | `KokpitLogActivityAction.php:35-49` |
| T-24-36 | Info disclosure | secret in hub or row | high | mitigate | CLOSED | `K/CreateIncidentTool.php:131-136`; `S/IncidentRows.php:132` (false); `D/Knowledge/Actions/Concerns/ChangesIncidentEntries.php:75,118` |
| T-24-37 | Info disclosure/Tampering | rows of hidden or foreign hub | high | mitigate | CLOSED | `S/IncidentRows.php:284,346-358`; `ChangesIncidentEntries.php:71,182-185`; see observation 1 |
| T-24-38 | Tampering | lost number, half incident, duplicates | medium | mitigate | CLOSED | `K/CreateIncidentTool.php:129-132`; `K/AddIncidentRowTool.php:91`; `tests/Concurrency/IncidentNumberConcurrencyTest.php` |
| T-24-39 | Repudiation | untraced row removal | medium | mitigate | CLOSED | `ChangesIncidentEntries.php:150`; `K/RemoveIncidentRowTool.php:35` |
| T-24-40 | Info disclosure | CRM data via knowledge tool | low | mitigate | CLOSED | `S/IncidentRows.php:296` (render omits the linked task) |
| T-24-41 | Info disclosure | secret in sub-page body | high | mitigate | CLOSED | `K/AddIncidentPageTool.php:109-119` |
| T-24-42 | Info disclosure | hidden hub or retrospective oracle | high | mitigate | CLOSED (sup n0y, 24-11) | `K/AddIncidentPageTool.php:98-101` (nothing written); sensitive text accepted (n0y-06); retrospective covered by T-24-49 |
| T-24-43 | Tampering | duplicate sub-pages | low | mitigate | CLOSED | `K/AddIncidentPageTool.php:107`; `D/Knowledge/Actions/CreateRetrospective.php:56,64` |
| T-24-44 | EoP | undeclared or mis-scoped tool | high | mitigate | CLOSED | `tests/Arch/McpSeamTest.php:508`; `tests/Audit/McpAccessTest.php:545` |
| T-24-45 | Info disclosure | canary leak | high | mitigate | CLOSED | `tests/Audit/McpCanaryAuditTest.php:549-916` |
| T-24-46 | Tampering | bypass of write paths or guard | high | mitigate | CLOSED | `tests/Arch/McpSeamTest.php:690,723`; `tf/ToolErrorsTest.php` |
| T-24-47 | Tampering | concurrent duplicate creates | medium | mitigate | CLOSED | `tests/Concurrency/McpIdempotencyConcurrencyTest.php:30,33` |
| T-24-48 | DoS | route cache drops MCP routes | low | mitigate | CLOSED | `vendor/laravel/mcp/src/Server/McpServiceProvider.php:97`; smoke check recorded in the ueo SUMMARY; see observation 5 |
| T-24-49 | Info disclosure | retrospective oracle | high | mitigate | CLOSED | `K/OpenRetrospectiveTool.php:94-113` |
| T-24-50 | Info disclosure | two-call inference | low | accept | CLOSED (accepted) | docblock of `K/OpenRetrospectiveTool.php`, 24-11-SUMMARY |
| T-24-51 | Tampering | write on hidden retrospective | low | mitigate | CLOSED | `CreateRetrospective.php:56,64` |
| T-24-52 | Tampering | duplicates after crash or takeover | medium | mitigate | CLOSED | `S/IdempotentToolCall.php:100-114`; `D/Api/Idempotency/IdempotencyStore.php:75-92,134`; takeover concurrency test |
| T-24-53 | Repudiation | overtaken call reports success | low | mitigate | CLOSED | `S/IdempotentToolCall.php:103-105` |
| T-24-54 | DoS | longer claim-row lock | low | accept | CLOSED (accepted) | claim stays outside the transaction, `IdempotentToolCall.php:79,100` |
| T-24-55 | Tampering | REST crash window | low | accept | CLOSED (accepted) | `Mw/EnsureIdempotency.php` has no transaction wrapper; owner decision in 24-12 |
| T-24-56 | Tampering | lost row update | medium | mitigate | CLOSED | `S/IncidentRows.php:158-164`; `McpIncidentRowConcurrencyTest.php` |
| T-24-57 | Info disclosure | hub hidden mid-update | medium | mitigate | CLOSED | `S/IncidentRows.php:160-168` |
| T-24-58 | DoS | deadlock with panel | low | mitigate | CLOSED | hub lock `IncidentRows.php:160-164`, then row `ChangesIncidentEntries.php:182-185` |
| T-24-59 | Tampering | tag removal not applied | low | mitigate | CLOSED | `S/ArticleWriteInput.php:368-369` |
| T-24-60 | Tampering | all-null client loses tags | low | accept | CLOSED (accepted) | contract stated, `ArticleWriteInput.php:160` |
| T-24-61 | Tampering | blind description overwrite | medium | mitigate | CLOSED | `C/UpdateTaskTool.php:132,152-164`; `D/Tasks/Actions/UpdateTaskDescription.php:77,84` |
| T-24-62 | Info disclosure | description reaches AI client | medium | mitigate | CLOSED | get_task only, `C/GetTaskTool.php:73-79`; not in allowlist `D/Tasks/Models/Task.php:88` |
| T-24-63 | Tampering | markup in description | low | mitigate | CLOSED | `S/PlainTextToHtml.php:34`; `S/PlainTextFromHtml.php:44` |
| T-24-64 | DoS | deadlock with panel task change | low | mitigate | CLOSED | `C/UpdateTaskTool.php:152-164` (UpdateTask first) |

### Quick 261202-ueo (IDs T-261202-ueo-NN)

| threat_id | category | component | sev | disposition | status | evidence |
|---|---|---|---|---|---|---|
| ueo-01 | Spoofing | mcp guard | critical | mitigate | CLOSED | `ActiveAdminUserProvider.php:19,39`; Passport TokenGuard resolves through `retrieveById`; `app/Providers/McpOAuthServiceProvider.php:57`; `tf/McpOAuthFlowTest.php:266` |
| ueo-02 | EoP | /oauth/authorize | high | mitigate | CLOSED | `routes/ai.php:70-78`; `Mw/EnsureActiveAdminApprovesMcp.php:29-32` |
| ueo-03 | Spoofing | consent screen | high | mitigate | CLOSED | `resources/views/oauth/authorize.blade.php:16,96,113`; `lang/cs/mcp.php:19`; silent approval off, `app/Http/Controllers/McpAuthorizationController.php:26-28` |
| ueo-04 | Tampering | redirect_uri, registration | high | mitigate | CLOSED | quick 261203-r7s: `app/Http/Controllers/Concerns/RequiresS256CodeChallenge.php` on authorize and approve; `tests/Feature/Mcp/McpOAuthPkceTest.php` |
| ueo-05 | DoS | /oauth/register | medium | mitigate | CLOSED | `config/kokpit.php:207-208`; `McpOAuthServiceProvider.php:76`; `D/Identity/Jobs/PruneUnusedOAuthClients.php:24-27`; `routes/console.php:66` |
| ueo-06 | Spoofing | /oauth/token | medium | mitigate | CLOSED | `routes/ai.php:62-63`; `config/kokpit.php:209`; verifier required and code revoked after use (league `AuthCodeGrant.php:154`); 10-minute TTL (PassportServiceProvider) |
| ueo-07 | Info disclosure | Passport private key | high | mitigate | CLOSED | `config/passport.php:40,42`; `ProductionConfigGuard.php:88`; `.gitignore:11,38`; no tracked key files; `lefthook.yml:13,22`; CONTRIBUTING deploy section |
| ueo-08 | EoP | Sanctum token at /mcp | high | mitigate | CLOSED | `routes/ai.php:83`; `tf/McpOAuthFlowTest.php:256` |
| ueo-09 | EoP | cookie / TransientToken | medium | mitigate | CLOSED | no `CreateFreshApiToken` or refresh route; `McpConnection.php:41` |
| ueo-10 | Tampering | approve and deny forms | medium | mitigate | CLOSED | web group `routes/ai.php:70`; Passport `RetrievesAuthRequestFromSession` checks `auth_token` |
| ueo-11 | Info disclosure | stolen token | medium | mitigate | CLOSED | `config/kokpit.php:204-205`; `McpOAuthServiceProvider.php:52-53`; rotation on by default; `D/Identity/Actions/RevokeMcpConnection.php:49-51`; see observation 3 |
| ueo-12 | Repudiation | approvals, revocations | medium | mitigate | CLOSED | `McpApproveAuthorizationController.php:39-42`; `RevokeMcpConnection.php:59-62` |
| ueo-13 | EoP | spatie role guard | medium | mitigate | CLOSED | `D/Identity/Models/User.php:66` |
| ueo-14 | DoS | scope under route cache | medium | mitigate | CLOSED | `McpOAuthServiceProvider.php:48-49` |
| ueo-15 | Spoofing | token audience | low | accept | CLOSED (accepted) | single protected resource |
| ueo-16 | Tampering | replay across Admins | low | mitigate | CLOSED | migration `2026_12_02_000300:30-38` |
| ueo-SC | Tampering | laravel/passport install | high | mitigate | CLOSED | commit f17c4c29: one direct requirement, lock only adds packages; MIT; license gate passes |

### Quick 261202-new (IDs T-261202-new-NN)

| threat_id | category | component | sev | disposition | status | evidence |
|---|---|---|---|---|---|---|
| new-01 | Tampering | link conversion | medium | mitigate | CLOSED | `S/PlainTextFromHtml.php:44,72` |
| new-02 | Spoofing | deceptive link label | low | mitigate | CLOSED | `PlainTextFromHtml.php:78` |
| new-03 | DoS | regex failure | low | mitigate | CLOSED | `PlainTextFromHtml.php:83,135` |
| new-04 | Info disclosure | link targets shown | low | accept | CLOSED (accepted) | Admin-only endpoint |
| new-05 | EoP | Partner text read by AI client | medium | transfer | CLOSED | transfer documented in `24-REVIEW.md:75-79` (WR-02); later marked untrusted in commit ab105652, `C/GetTaskTool.php:35,39,77` |
| new-SC | Tampering | installs | high | accept | CLOSED (accepted) | no dependency file changes in b826efd9..620bd998 |

### Quick 261203-n0y (IDs T-261203-n0y-NN)

| threat_id | category | component | sev | disposition | status | evidence |
|---|---|---|---|---|---|---|
| n0y-01 | Info disclosure | warning step | high | mitigate | CLOSED | `app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php:577-580,597-609`; sole opt-in call at `:605` |
| n0y-02 | Tampering | confirmed preview | high | mitigate | CLOSED | `ArticleScreens.php:629-642`; `#[Locked]` at `.../Pages/ViewKnowledgeArticle.php:29-30` |
| n0y-03 | Spoofing | crafted preview link | medium | mitigate | CLOSED | `ArticleScreens.php:633-640` (no argument path) |
| n0y-04 | EoP | Partner or guest | high | mitigate | CLOSED | `ViewKnowledgeArticle.php:40,53`; `ArticleScreens.php:602,630`; `D/Knowledge/Export/ArticleMarkdownExport.php:122`; `tests/Audit/KnowledgeCanaryAuditTest.php:602-607` |
| n0y-05 | Info disclosure | sub-page of sensitive incident | medium | mitigate | CLOSED | `ArticleMarkdownExport.php:77,126`; `ArticleScreens.php:650` |
| n0y-06 | Info disclosure | sensitive answer oracle | low | accept | CLOSED (accepted) | owner decision 2026-12-03 |
| n0y-07 | Info disclosure | MCP error text | high | mitigate | CLOSED | `lang/cs/mcp.php:27`; `S/ToolErrors.php:35-36` (only the action label) |
| n0y-08 | Tampering | MCP writes to sensitive content | high | mitigate | CLOSED | every write resolves through ArticleReader; `S/IncidentRows.php:160-168` re-locks on update; see observation 1 |
| n0y-09 | Repudiation | export not logged | low | accept | CLOSED (accepted) | plan-time |
| n0y-10 | Tampering | update_article race | low | accept | CLOSED (accepted) | plan-time |
| n0y-SC | Tampering | installs | high | accept | CLOSED (accepted) | no dependency file changes in 3364408d..c80377f7 |

### Quick 261203-r7s (PKCE S256 enforcement)

| threat_id | category | component | sev | disposition | status | evidence |
|---|---|---|---|---|---|---|
| r7s-01 | Spoofing | plain or omitted PKCE method | high | mitigate | CLOSED | `RequiresS256CodeChallenge`; `McpOAuthPkceTest` |
| r7s-02 | Spoofing | confidential client without PKCE | high | mitigate | CLOSED | same |
| r7s-03 | Tampering | approve or deny without a validated GET | medium | mitigate | CLOSED | `McpOAuthPkceTest` |
| r7s-04 | Tampering | pending request from before the rule | medium | mitigate | CLOSED | `refuseUnlessS256Bound` in the approve controller |
| r7s-05 | Spoofing | plain-bound code issued just before deploy | low | accept | CLOSED (accepted) | code lifetime of at most 10 minutes |
| r7s-06 | Info disclosure | refusal text | low | accept | CLOSED (accepted) | fixed hint naming only the parameter |
| r7s-SC | Tampering | installs | high | accept | CLOSED (accepted) | no dependency change |

---

## Accepted Risks Log

| Threat ref | Rationale | Accepted by |
|---|---|---|
| T-24-06 | Article text is returned as data and labelled untrusted; cannot be fully prevented server-side | plan-time disposition |
| T-24-SC (24-02..15) | These plans install no package | plan-time disposition |
| T-24-50 | Open-then-list inference is inherent to a get-or-create | owner, chat, 2026-12-02 |
| T-24-54 | One indexed single-row update held inside the transaction | plan-time disposition |
| T-24-55 | REST Idempotency-Key keeps its crash window | owner, chat, 2026-12-02 |
| T-24-60 | A client sending every optional field as null loses tags; the contract is explicit | plan-time disposition |
| T-261202-ueo-15 | Tokens serve this instance's single protected resource | plan-time disposition |
| T-261202-new-04 | Link targets are already visible to the Admin | plan-time disposition |
| T-261202-new-SC | No package installed or upgraded | plan-time disposition |
| T-261203-n0y-06 | The sensitive answer reveals only that a known live id is sensitive | owner decision, 2026-12-03 |
| T-261203-n0y-09 | Confirmed sensitive export is not logged (single Admin) | plan-time disposition |
| T-261203-n0y-10 | One-request race in update_article | plan-time disposition |
| T-261203-n0y-SC | No package installed or upgraded | plan-time disposition |
| T-261203-r7s-05 | Short-lived codes from before the deploy | plan-time disposition |
| T-261203-r7s-06 | The hint names only the parameter | plan-time disposition |
| T-261203-r7s-SC | No package installed or upgraded | plan-time disposition |

## Unregistered Flags

None. Phase SUMMARY files with a `## Threat Flags` section report nothing beyond their threat models, as does the n0y SUMMARY. `24-11-SUMMARY.md` and the ueo and new SUMMARY files have no such section.

## Observations (not counted, no register entry)

1. **Hub visibility under lock:** only `update_incident_row` re-checks it. `add_incident_row`, `remove_incident_row` and `add_incident_page` have a one-request window if the hub turns sensitive after resolution. `24-REVIEW.md` IN-02 records this for add and remove. The accepted race n0y-10 names only update_article, so consider logging these too.
2. **Least privilege:** per-area separation (knowledge/CRM, read/write) no longer exists. Every approved connection holds all four abilities (owner decision L-3). This affects how T-24-02, T-24-07 and T-24-22 were closed.
3. **Disconnect race:** the ueo SUMMARY notes that a token refresh already in flight during disconnect can still issue a new token pair. It is not in the register or the accepted log.
4. **Partner-written task text:** the untrusted notice from new-05 is a warning to the AI client, not an enforced boundary.
5. **Route cache (T-24-48):** the recorded smoke check asserted only that the scope is known with cached routes, not that `/mcp` is in the cache. I did not re-run it.
6. **Sensitive copy limits (n0y SUMMARY):** the server cannot tell whether the warning was displayed, and the confirm handler does not re-check the modal mode. Both are Admin-only.

---

## Security Audit Trail

| Audit Date | Threats Total | Closed | Open | Run By |
|------------|---------------|--------|------|--------|
| 2026-12-03 | 100 | 99 | 1 | gsd-security-auditor |
| 2026-12-03 | 107 | 107 | 0 | fix of T-261202-ueo-04 (quick 261203-r7s), full suite green |

**Approval:** verified 2026-12-03
