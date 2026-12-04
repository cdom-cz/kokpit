---
phase: "23"
slug: "client-sharing-and-ai-export"
status: draft
nyquist_compliant: false
wave_0_complete: false
created: "2026-11-29"
---

# Phase 23 — Validation Strategy

> Per-phase validation contract for feedback sampling during execution.

---

## Test Infrastructure

| Property | Value |
|----------|-------|
| **Framework** | Pest 5 on PHPUnit 13 with the Laravel plugin |
| **Config file** | `phpunit.xml`, `tests/Pest.php` (suites Unit, Feature, Arch, Isolation, Audit, Concurrency) |
| **Quick run command** | `ddev exec vendor/bin/pest tests/Feature/Knowledge/<File>Test.php` (after merge into the HEAD branch) |
| **Full suite command** | `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency`, then `--testsuite=Audit`, Pint and PHPStan |
| **Constraint** | No suites or migrations inside a worktree; no `--parallel` |

---

## Sampling Rate

- **After every task commit (worktree):** cheap checks only (Pint on touched files, PHPStan where it needs no DB)
- **After every plan wave (HEAD branch):** run the touched test files with `ddev exec vendor/bin/pest <files>`
- **Before `/gsd-verify-work`:** full suite, Audit suite, Pint and PHPStan green
- **Max feedback latency:** 300 seconds

---

## Per-Task Verification Map

Filled from all 27 tasks of plans 23-01 to 23-10 (derived from the Phase Requirements -> Test Map in `23-RESEARCH.md`, Validation Architecture). The command is the task's post-merge Pest command, copied verbatim from its `<verify>`; it runs only after the wave merge on the HEAD branch in DDEV, one process at a time, never `--parallel`. Every task also has a worktree gate (`php -l` and greps, checked with `bash -n` at plan time) in its plan. File Exists: ✅ the file exists at the phase base, ❌ W0 the task creates it, ❌ (task) an earlier task of the phase creates it.

| Task ID | Plan | Wave | Requirement | Threat Ref | Secure Behavior | Test Type | Automated Command | File Exists | Status |
|---------|------|------|-------------|------------|-----------------|-----------|-------------------|-------------|--------|
| 23-01-01 | 01 | 1 | SHARE-02, SEC-04 | T-23-01, T-23-03 | Partner A reads only the shared general article of the own client and its image; an unshared one answers like a missing one | Isolation | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Isolation/SharedKnowledgeVisibilityTest.php` | ❌ W0 | ⬜ pending |
| 23-01-02 | 01 | 1 | SHARE-02, SHARE-03, SEC-04 | T-23-01, T-23-02, T-23-04 | every non-visible state hidden (sensitive, other kinds, archived also through withTrashed, other client, hidden or archived project, archived client); every Partner ability but view refused; view re-asks the scope; the Phase 18 and 21 seam tests grant a Partner of the client viewAny on articles and nothing else | Isolation | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Isolation/SharedKnowledgeVisibilityTest.php tests/Isolation/KnowledgeVisibilityTest.php tests/Isolation/IncidentVisibilityTest.php` | ❌ (23-01-01) / ✅ / ✅ | ⬜ pending |
| 23-01-03 | 01 | 1 | SHARE-02, SHARE-04 | T-23-03, T-23-05 | image route 200 only for a shared image of the own client, the same 404 for every other image even with the right ETag, D-12 headers unchanged | Feature, Isolation | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/KnowledgeAttachmentRouteTest.php tests/Isolation/SharedKnowledgeVisibilityTest.php` | ✅ / ❌ (23-01-01) | ⬜ pending |
| 23-02-01 | 02 | 1 | SHARE-04, SEC-04 | T-23-06 | the audit declares the opened article; share and export false in every Partner state; the Admin is allowed every row | Audit, Isolation | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Audit/PartnerActionsTest.php tests/Isolation/CanaryRegistryTest.php` | ✅ | ⬜ pending |
| 23-02-02 | 02 | 1 | SHARE-04 | T-23-06, T-23-07 | own shared canary image served, client B's the same 404; article and image channels declared foreign | Isolation, Audit | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Isolation/RouteWalkTest.php tests/Audit/PartnerActionsTest.php tests/Audit/ChannelMatrixTest.php` | ✅ | ⬜ pending |
| 23-02-03 | 02 | 1 | SHARE-01, SHARE-02, AI-02 (copy) | T-23-08 | the phase copy exists once; no kind-change row; pinned groups untouched | Feature | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/KnowledgeLangTest.php` | ✅ | ⬜ pending |
| 23-03-01 | 03 | 2 | SHARE-01 | T-23-10 | share action only for the Admin, after a confirmation naming the client | Feature (Livewire) | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/ShareActionScreenTest.php` | ❌ W0 | ⬜ pending |
| 23-03-02 | 03 | 2 | SHARE-01, SEC-04 | T-23-09, T-23-10, T-23-11, T-23-12 | eligibility rechecked on the locked row; a sensitive article is never shared, also in the race; no version; one metadata activity row; every non-Admin refused | Feature, Arch | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/ShareArticleTest.php tests/Feature/Knowledge/ShareActionScreenTest.php tests/Feature/Knowledge/ArchiveArticleTest.php tests/Feature/Knowledge/KnowledgeArticleResourceTest.php tests/Arch/KnowledgeSeamTest.php` | ❌ W0 / ❌ (23-03-01) / ✅ | ⬜ pending |
| 23-03-03 | 03 | 2 | SHARE-01 | — | archive and restore tell the Admin what the client sees (D-05); restore keeps the flag; edit hints | Feature (Livewire) | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/ShareActionScreenTest.php tests/Feature/Knowledge/ArchiveArticleTest.php tests/Feature/Knowledge/EditKnowledgeArticleTest.php` | ❌ (23-03-01) / ✅ | ⬜ pending |
| 23-04-01 | 04 | 3 | SHARE-01, SEC-04 | T-23-13, T-23-15 | marking a shared article sensitive withdraws the sharing in the same write, never as a CHECK error | Feature | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/SharingWithdrawalTest.php tests/Feature/Knowledge/EditKnowledgeArticleTest.php tests/Feature/Knowledge/SaveArticleTest.php` | ❌ W0 / ✅ | ⬜ pending |
| 23-04-02 | 04 | 3 | SHARE-01, SEC-04 | T-23-13, T-23-14 | every cause and every writer withdraws; client_visible has three reviewed writers | Feature, Arch | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/SharingWithdrawalTest.php tests/Arch/KnowledgeSeamTest.php tests/Feature/Knowledge/VersionRestoreModalTest.php tests/Feature/Knowledge/RestoreVersionTest.php tests/Feature/Knowledge/IncidentEntriesTest.php` | ❌ (23-04-01) / ✅ | ⬜ pending |
| 23-05-01 | 05 | 2 | SHARE-02, SHARE-04 | T-23-16, T-23-17 | Partner Znalosti list and detail through the scoped model only; declared field surfaces equal the runtime ones | Feature, Isolation, Audit, Arch | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php tests/Isolation/RouteWalkTest.php tests/Audit/PartnerActionsTest.php tests/Audit/AccessMatrixTest.php tests/Arch/PanelRegistryTest.php` | ❌ W0 / ✅ | ⬜ pending |
| 23-05-02 | 05 | 2 | SHARE-02 | T-23-17, T-23-20 | flat read-only list, escaped title filter, no body in the query, no count side channel | Feature | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php tests/Feature/Search/AccentInsensitiveSearchTest.php` | ❌ (23-05-01) / ✅ | ⬜ pending |
| 23-05-03 | 05 | 2 | SHARE-02, SHARE-03 | T-23-16, T-23-18 | detail shows nothing internal; hostile bodies inert; the same 404 for every non-visible case, also on a Livewire update after withdrawal | Feature (Livewire), Arch | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php tests/Feature/Knowledge/KnowledgeArticleResourceTest.php tests/Arch/KnowledgeSeamTest.php` | ❌ (23-05-01) / ✅ | ⬜ pending |
| 23-06-01 | 06 | 3 | SHARE-02 | T-23-19 | a 5xx shows the Czech state without exception, URL or id; the 404 is unchanged | Feature | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/PartnerLoadFailureTest.php` | ❌ W0 | ⬜ pending |
| 23-06-02 | 06 | 3 | SHARE-04 | T-23-28 | a Partner menu holds the one Znalosti item and no Admin knowledge entry | Isolation, Feature | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Isolation/KnowledgeScreensTest.php tests/Feature/Knowledge/KnowledgeNavigationTest.php tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php` | ✅ / ❌ (23-05-01) | ⬜ pending |
| 23-06-03 | 06 | 3 | SHARE-04 | — | the two Admin Znalosti tabs stay Admin-only and their access reason no longer promises client sharing for a later phase | Isolation, Feature, Arch | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Isolation/KnowledgeTabsTest.php tests/Feature/Knowledge/KnowledgeTabsTest.php tests/Arch/PanelRegistryTest.php` | ✅ | ⬜ pending |
| 23-07-01 | 07 | 3 | AI-01, AI-02 | T-23-24, T-23-31 | the modal holds exactly the canonical export; symfony/yaml promoted with no locked version changed | Feature (Livewire) | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/CopyMarkdownForAiActionTest.php` | ❌ W0 | ⬜ pending |
| 23-07-02 | 07 | 3 | AI-01, SEC-04 | T-23-22, T-23-23, T-23-24 | fixed grammar, deterministic, nothing internal, hostile values cannot break out; every non-Admin not found and never the 403 of the sensitive refusal | Feature | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/ArticleMarkdownExportTest.php` | ❌ W0 | ⬜ pending |
| 23-07-03 | 07 | 3 | AI-02, SEC-04 | T-23-21, T-23-22 | the action on all four view screens; disabled for a sensitive article; race and forged mount refused; the fill aborts 404 for a non-Admin | Feature (Livewire), Arch | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/CopyMarkdownForAiActionTest.php tests/Feature/Knowledge/IncidentScreensTest.php tests/Feature/Knowledge/IncidentPagesTest.php tests/Feature/Knowledge/RetrospectiveScreensTest.php tests/Arch/KnowledgeSeamTest.php` | ❌ (23-07-01) / ✅ | ⬜ pending |
| 23-08-01 | 08 | 4 | AI-02, SEC-04 | T-23-29 | every non-Admin gets 404 on the article view screen: GET, Livewire mount, replayed snapshot and the copy-action mount | Isolation, Arch | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Isolation/KnowledgeScreensTest.php tests/Feature/Knowledge/CopyMarkdownForAiActionTest.php tests/Arch/KnowledgePageReuseTest.php` | ✅ / ❌ (23-07-01) | ⬜ pending |
| 23-08-02 | 08 | 4 | SHARE-04 | T-23-30 | route walk and access matrix: 404 on the four export-path view routes, 403 on every other Admin-only route | Isolation, Audit, Feature | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Isolation/RouteWalkTest.php tests/Audit/AccessMatrixTest.php tests/Feature/Knowledge/KnowledgeImageScreensTest.php tests/Feature/Knowledge/KnowledgeArticleImagesRelationManagerTest.php` | ✅ | ⬜ pending |
| 23-09-01 | 09 | 5 | SHARE-04 | T-23-25 | canaries of every visibility state for both clients; Partner A sees only the own shared canary and its image | Audit, Isolation | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Audit/KnowledgeCanaryAuditTest.php tests/Isolation/CanaryRegistryTest.php tests/Isolation/RouteWalkTest.php` | ❌ W0 / ✅ | ⬜ pending |
| 23-09-02 | 09 | 5 | SHARE-04, SEC-04 | T-23-25, T-23-26 | Livewire components, forged share, stop and export calls, search, history and declarations refuse Partner A; readable columns pinned | Audit, Isolation | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Audit/KnowledgeCanaryAuditTest.php tests/Isolation/PartnerSafeColumnsTest.php` | ❌ (23-09-01) / ✅ | ⬜ pending |
| 23-09-03 | 09 | 5 | SHARE-04, SEC-04 | T-23-27 | phase copy pinned; roadmap criterion 5 reads as built (D-17); CONTRIBUTING corrected | Feature | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/KnowledgeLangTest.php tests/Feature/Repo/RepositoryFilesTest.php` | ✅ | ⬜ pending |
| 23-10-01 | 10 | 4 | SEC-04, SHARE-04 | T-23-29, T-23-32 | the incident hub, archived hub and retrospective view URLs answer every non-Admin 404 with no record text; every other incident and retrospective URL and the post-mortem components keep 403 | Isolation | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Isolation/IncidentAndRetrospectiveScreensTest.php` | ✅ | ⬜ pending |
| 23-10-02 | 10 | 4 | SEC-04, SHARE-04 | T-23-29, T-23-32 | hub, sub-page and retrospective view screens answer a Partner 404 on a GET and a Livewire mount; every other screen keeps 403; no record text leaks | Feature (Livewire) | `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Knowledge/IncidentScreensTest.php tests/Feature/Knowledge/RetrospectiveScreensTest.php tests/Feature/Knowledge/IncidentPagesTest.php tests/Feature/Knowledge/IncidentHubSectionsTest.php` | ✅ | ⬜ pending |

*Status: ⬜ pending · ✅ green · ❌ red · ⚠️ flaky*

Threat IDs: every `T-23-NN` names one threat in one plan (T-23-01 to T-23-32). `T-23-SC` is the reserved supply-chain row that every plan keeps with the same threat (package installs) and disposition (accept: no plan installs a package); it is never a plan-specific threat, so no task references it. The one plan-specific supply-chain change, the constraint promotion of symfony/yaml in 23-07, is T-23-31.

Requirement coverage: SHARE-01 (23-02-03, 23-03-01 to 23-03-03, 23-04-01, 23-04-02), SHARE-02 (23-01-01 to 23-01-03, 23-02-03, 23-05-01 to 23-05-03, 23-06-01), SHARE-03 (23-01-02, 23-05-03), SHARE-04 (23-01-03, 23-02-01, 23-02-02, 23-05-01, 23-06-02, 23-06-03, 23-08-02, 23-09-01 to 23-09-03, 23-10-01, 23-10-02), SEC-04 (23-01-01, 23-01-02, 23-02-01, 23-03-02, 23-04-01, 23-04-02, 23-07-02, 23-07-03, 23-08-01, 23-09-02, 23-09-03, 23-10-01, 23-10-02), AI-01 (23-07-01, 23-07-02), AI-02 (23-02-03, 23-07-01, 23-07-03, 23-08-01).

---

## Wave 0 Requirements

- [ ] new test files, each created by the task named: `tests/Isolation/SharedKnowledgeVisibilityTest.php` (23-01-01), `tests/Feature/Knowledge/ShareActionScreenTest.php` (23-03-01), `tests/Feature/Knowledge/ShareArticleTest.php` (23-03-02), `tests/Feature/Knowledge/SharingWithdrawalTest.php` (23-04-01), `tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php` (23-05-01), `tests/Feature/Knowledge/PartnerLoadFailureTest.php` (23-06-01), `tests/Feature/Knowledge/CopyMarkdownForAiActionTest.php` (23-07-01), `tests/Feature/Knowledge/ArticleMarkdownExportTest.php` (23-07-02), `tests/Audit/KnowledgeCanaryAuditTest.php` (23-09-01)
- [ ] `KnowledgeFixtures::shared(...)` helper
- [ ] extended `CanaryRegistry` knowledge fixture, `PartnerMatrix` rows, `RouteWalkTest` `my-knowledge` row
- [ ] promote `symfony/yaml` to `require`

---

## Manual-Only Verifications

Every phase behavior has automated verification. Two end-of-phase visual checks (human-verify mode end-of-phase) complement it and are collected by 23-09:

| Behavior | Plan task | Why manual |
|----------|-----------|------------|
| Partner Znalosti list and detail in light and dark mode (three columns, filter above the table, clamped long title with tooltip, muted meta line, body card like the Admin view) | 23-05-03 | visual styling |
| Kopírovat jako Markdown pro AI pastes exactly the preview into a text editor; the disabled button of a sensitive article shows its tooltip on hover and on keyboard focus | 23-07-03 | the real OS clipboard and focus behaviour are outside the test browser |

---

## Validation Sign-Off

- [ ] All tasks have `<automated>` verify or Wave 0 dependencies
- [ ] Sampling continuity: no 3 consecutive tasks without automated verify
- [ ] Wave 0 covers all MISSING references
- [ ] No watch-mode flags
- [ ] Feedback latency < 300s
- [ ] `nyquist_compliant: true` set in frontmatter

**Approval:** pending
