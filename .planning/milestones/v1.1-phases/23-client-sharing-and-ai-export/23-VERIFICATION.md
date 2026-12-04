---
phase: 23-client-sharing-and-ai-export
verified: 2026-12-03T13:42:26Z
status: passed
score: 5/5 must-haves verified
covered_files:
  - ".planning/phases/23-client-sharing-and-ai-export/23-01-PLAN.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-01-SUMMARY.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-02-PLAN.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-02-SUMMARY.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-03-PLAN.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-03-SUMMARY.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-04-PLAN.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-04-SUMMARY.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-05-PLAN.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-05-SUMMARY.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-06-PLAN.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-06-SUMMARY.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-07-PLAN.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-07-SUMMARY.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-08-PLAN.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-08-SUMMARY.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-09-PLAN.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-09-SUMMARY.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-10-PLAN.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-10-SUMMARY.md"
  - ".planning/phases/23-client-sharing-and-ai-export/23-UAT.md"
  - "app/Domain/Knowledge/Actions/RestoreVersion.php"
  - "app/Domain/Knowledge/Actions/SaveArticle.php"
  - "app/Domain/Knowledge/Actions/SaveResult.php"
  - "app/Domain/Knowledge/Actions/ShareArticle.php"
  - "app/Domain/Knowledge/Actions/SharingWithdrawal.php"
  - "app/Domain/Knowledge/Actions/StopSharingArticle.php"
  - "app/Domain/Knowledge/Exceptions/SensitiveArticleNotExportable.php"
  - "app/Domain/Knowledge/Exceptions/SharingNotAllowed.php"
  - "app/Domain/Knowledge/Export/ArticleMarkdownExport.php"
  - "app/Domain/Knowledge/Models/KnowledgeArticle.php"
  - "app/Domain/Knowledge/Models/KnowledgeArticleImage.php"
  - "app/Domain/Knowledge/Policies/KnowledgeArticleImagePolicy.php"
  - "app/Domain/Knowledge/Policies/KnowledgeArticlePolicy.php"
  - "app/Filament/Partner/Resources/PartnerKnowledgeResource.php"
  - "app/Filament/Partner/Resources/PartnerKnowledgeResource/Pages/ListPartnerKnowledge.php"
  - "app/Filament/Partner/Resources/PartnerKnowledgeResource/Pages/ViewPartnerKnowledge.php"
  - "app/Filament/Resources/ClientResource/RelationManagers/ClientKnowledgeRelationManager.php"
  - "app/Filament/Resources/KnowledgeArticleResource.php"
  - "app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php"
  - "app/Filament/Resources/KnowledgeArticleResource/Concerns/ManagesVersionActions.php"
  - "app/Filament/Resources/KnowledgeArticleResource/Pages/EditKnowledgeArticle.php"
  - "app/Filament/Resources/KnowledgeArticleResource/Pages/ViewKnowledgeArticle.php"
  - "app/Filament/Resources/ProjectResource/RelationManagers/ProjectKnowledgeRelationManager.php"
  - "app/Filament/Resources/RetrospectiveResource/Pages/ViewRetrospective.php"
  - "app/Filament/Support/CopyToClipboardAction.php"
  - "app/Filament/Support/SharingWithdrawalNotification.php"
  - "app/Http/Controllers/KnowledgeAttachmentController.php"
  - "app/Providers/AccessServiceProvider.php"
  - "composer.json"
  - "lang/cs/knowledge.php"
  - "resources/js/kokpit-clipboard.js"
  - "resources/views/errors/500.blade.php"
  - "resources/views/errors/503.blade.php"
  - "resources/views/filament/knowledge/article-meta.blade.php"
  - "resources/views/filament/knowledge/partner-meta.blade.php"
  - "tests/Arch/KnowledgeSeamTest.php"
  - "tests/Audit/KnowledgeCanaryAuditTest.php"
  - "tests/Feature/Knowledge/ArticleMarkdownExportTest.php"
  - "tests/Feature/Knowledge/CopyMarkdownForAiActionTest.php"
  - "tests/Feature/Knowledge/PartnerKnowledgeScreensTest.php"
  - "tests/Feature/Knowledge/PartnerLoadFailureTest.php"
  - "tests/Feature/Knowledge/ShareActionScreenTest.php"
  - "tests/Feature/Knowledge/ShareArticleTest.php"
  - "tests/Feature/Knowledge/SharingWithdrawalTest.php"
  - "tests/Isolation/SharedKnowledgeVisibilityTest.php"
covered_digest: "v4:sha256:336afb6c22f7cdfa3572917f8a73fb6deace29b4857943ab7bc187b1bfd06052"
behavior_unverified: 0
overrides_applied: 0
---

# Phase 23: Client Sharing and AI Export Verification Report

**Phase Goal:** Admin shares selected general articles with the client they belong to, a Partner reads exactly those and nothing else, and any non-sensitive article can be taken out as canonical AI-readable Markdown
**Verified:** 2026-12-03T13:42:26Z
**Status:** passed
**Re-verification:** No. This regenerates a stale report that had no `gaps:` section, so it is a full initial-mode verification of the current code.

## Goal Achievement

### Observable Truths (ROADMAP success criteria; plan truths are merged into them)

| # | Truth | Status | Evidence |
|---|-------|--------|----------|
| 1 | Admin shares a general client-linked article after a confirmation dialog; the switch is not offered without a client link, for incidents, sub-pages, retrospectives or a sensitive article; marking a shared article sensitive withdraws sharing | VERIFIED | `ShareArticle::canBeShared()` (general, client linked, not sensitive, not archived) gates `shareAction` and is re-checked on the locked row. Policy `share` is false for every Partner. The `saving` hook in `KnowledgeArticle::booted()` clears `client_visible` when a shared row becomes sensitive or its client changes. `SaveArticle` reports the reason to the edit screen and the version restore. The state transitions are exercised by `ShareArticleTest`, `ShareActionScreenTest` and `SharingWithdrawalTest` (run, passing). UAT 1, 3 and 4 passed |
| 2 | A Partner sees a flat, read-only list of own-client shared articles without folders, tags, versions or edit actions, opens each including images; a project-linked article appears only while the project is visible | VERIFIED | `constrainForPartner()` is the single rule (client, flag, kind general, not sensitive, not archived, scoped `Project::query()`, client not archived). `PartnerKnowledgeResource` does not override the query, has three columns, one title filter, no record actions, simple pagination; the detail re-checks `canView` on every request. The image route requires `view` on the owning article, otherwise 404. Hostile-body and image truths (plan 23-05, backstop) are exercised by `PartnerKnowledgeScreensTest` (run, passing). UAT 2 passed |
| 3 | The Partner audit with knowledge canaries for every visibility state passes: no sensitive, unshared, incident, sub-page, retrospective, version history or other client's article through any screen, search, image, route or component | VERIFIED | `KnowledgeCanaryAuditTest`, `SharedKnowledgeVisibilityTest`, `PartnerSafeColumnsTest` run and passing; the full suite (Audit included) reported green on HEAD. `client_visible` is not referenced anywhere in `app/Mcp`, `app/Http` or `app/Domain/Api`. See WR-02 below for the one edge of the image rule that the audit does not probe |
| 4 | Every non-sensitive article has a canonical export (YAML front matter, then the original body unchanged) and Copy as Markdown for AI copies exactly that text | VERIFIED | `ArticleMarkdownExport::handle` returns the front matter plus `body_md` untouched, fixed key order, no flags in the dump. The action fills a read-only textarea from the exporter; `kokpitCopyText` writes that textarea's value; the script is registered in `AppServiceProvider` and the published asset equals the source. `ArticleMarkdownExportTest`, `CopyMarkdownForAiActionTest`, `CopyToClipboardActionTest` pass. UAT 5 passed (paste equals preview) |
| 5 | A sensitive article is left out of every export: action visible but disabled (D-17), direct export refused | VERIFIED | `copyMarkdownForAiAction` is disabled with a tooltip; the exporter checks the `export` ability first, then throws `SensitiveArticleNotExportable`. Race case covered by `CopyMarkdownForAiActionTest`. UAT 6 passed. See WR-04 for sub-pages of a sensitive incident |

**Score:** 5/5 truths verified (0 present, behavior-unverified)

### Plan Wording That Differs From the Code (judged met in intent)

Plan 23-07 and 23-08 truths say every non-Admin, including a Partner without a client and a user without a role, gets 404 on the four Admin view screens. In the code only an account that can enter the panel (a Partner with a live client) gets 404. The other two get 403 on every panel URL, because `User::canAccessPanel()` refuses them before any page runs (pinned by commit 7f3c4a26). The 403 is the same for every id, so it reveals nothing and no export is reachable. I do not treat this as a gap. To record it formally, the owner can add:

```yaml
overrides:
  - must_have: "Every signed-in non-Admin (a Partner with or without a client, a user without a role) gets 404 on the view screens"
    reason: "Accounts without panel access are refused with a uniform 403 by the panel before the page; nothing is revealed"
    accepted_by: "{name}"
    accepted_at: "{ISO timestamp}"
```

### Required Artifacts and Key Links

`verify.artifacts` and `verify.key-links` were run on all 10 plans. All 32 key links are verified. All artifacts pass except one pattern check:

| Artifact | Result | Assessment |
|----------|--------|------------|
| `app/Domain/Knowledge/Models/KnowledgeArticle.php` | pattern `static::saving(` missing (23-04) | Not a defect: the hook is registered as `self::saving(` (Pint rule), same behaviour, verified by reading the code and by `SharingWithdrawalTest` |

All other phase artifacts exist, are substantive and are wired (scope and policies registered in `AccessServiceProvider`, header actions called from the four view pages, Partner resource on the scoped model, error views picked up by the framework).

### Data-Flow Trace (Level 4)

| Artifact | Data | Source | Status |
|----------|------|--------|--------|
| Partner list | table rows | scoped Eloquent query on `knowledge_articles` | FLOWING |
| Partner detail | body HTML | `KnowledgeMarkdown::render(body_md, ArticleImages::forBody)` | FLOWING |
| Copy modal textarea | `markdown` | `ArticleMarkdownExport::handle` (database read) | FLOWING |

### Behavioral Spot-Checks

| Behavior | Command | Result | Status |
|----------|---------|--------|--------|
| Sharing, withdrawal, Partner screens, canary audit, export, copy action, image route, load failure, seam rules | `ddev exec php -d memory_limit=1G vendor/bin/pest` on 13 phase test files | 202 passed, 10092 assertions | PASS |
| Full suite on HEAD | reported by the caller, not rerun | 10612 passed, 3 skipped | PASS (reported) |

### Probe Execution

SKIPPED: the phase declares no probes.

### Requirements Coverage

All seven IDs appear in PLAN frontmatter and are mapped to Phase 23 in REQUIREMENTS.md. No orphaned requirement.

| Requirement | Source Plans | Status | Evidence |
|-------------|--------------|--------|----------|
| SHARE-01 | 23-02, 23-03, 23-04 | SATISFIED | Share and stop actions with confirmation, locked-row write, automatic withdrawal |
| SHARE-02 | 23-01, 23-02, 23-05, 23-06 | SATISFIED | Client scope and flat read-only Partner list |
| SHARE-03 | 23-01, 23-05 | SATISFIED | Project clause through the scoped Project query |
| SHARE-04 | 23-01, 23-02, 23-05, 23-06, 23-08, 23-09, 23-10 | SATISFIED | Canary audit, route walk, Partner matrix |
| SEC-04 | 23-01, 23-02, 23-03, 23-04, 23-07, 23-08, 23-09, 23-10 | SATISFIED | Sensitive article cannot be shared or exported (see WR-04) |
| AI-01 | 23-07 | SATISFIED | `ArticleMarkdownExport` |
| AI-02 | 23-02, 23-07, 23-08 | SATISFIED | Copy action on all four view screens; UAT 5 |

### Test Quality Audit

No skipped, focused or todo tests in the phase's requirement-linked files; the one skip found (`AccessMatrixTest`) is conditional, for test-only rows when the canary harness is off. Expected export values are literals, not generated from the system under test. Assertions are value and behaviour level. Blockers: 0.

### Decision Coverage

19/19 trackable CONTEXT.md decisions are honored by shipped artifacts (`check.decision-coverage-verify`, non-blocking). The check is textual; WR-03 shows where D-04's "Admin sees a notification" does not hold on the later MCP path.

### Anti-Patterns Found

No TBD, FIXME, XXX, TODO or HACK markers and no stubs in the phase's implementation and test files.

### Open Review Findings (not gaps; owner triage pending)

The four warnings of 23-REVIEW.md are still `open`. I checked each against the code. None falsifies a roadmap success criterion as the contract is worded, but WR-02 to WR-04 touch confidentiality and deserve an explicit decision before or soon after shipping.

| ID | Confirmed in code | Why it does not fail a truth |
|----|-------------------|------------------------------|
| WR-01 Sharing reports success while the Partner cannot see the article (hidden project) | Yes: `canBeShared()` ignores project visibility; dialog says the Partner will see it | Hiding is required by criterion 2 (D-09); the Admin-facing statement is wrong |
| WR-02 Images removed or redacted from a shared article stay fetchable by a Partner who knows the address | Yes: the image scope follows the article, not the current body | D-11 authorises by owning article. It is the closest edge to criterion 3 ("version history ... image") |
| WR-03 MCP writes to a shared article reach the client at once; an MCP withdrawal sends no notification | Yes: `UpdateArticleTool` drops `$result->withdrawn` | MCP is Phase 24 code; the withdrawal itself still happens through the model hook, and the panel paths notify |
| WR-04 The panel exports a non-sensitive sub-page of a sensitive incident, which MCP refuses | Yes: the exporter reads only the article's own flag | D-15 says every non-sensitive article. The owner's later stricter rule (PD-24-15) is scoped to MCP paths |

The four info findings (IN-01 to IN-04) also remain open.

One further note from inspection, not reproduced: a textarea value normalises CRLF to LF, so a body stored with CRLF line endings would be copied with LF. The panel editor writes LF; the exporter output itself is unchanged.

### Human Verification

None outstanding. The human checks harvested from plans 23-05 (light and dark Partner screens) and 23-07 (clipboard paste, greyed button with tooltip) are covered by 23-UAT.md tests 2, 5 and 6; UAT records 6/6 passed by the user, and no application, resource, test, language or dependency file changed after the UAT commit.

### Bookkeeping Notes (not gaps)

`.planning/REQUIREMENTS.md` still shows the seven IDs as unchecked and "Pending", and ROADMAP.md still shows the Phase 23 plans unchecked.

### Gaps Summary

No gaps. All five success criteria are backed by code that exists, is wired and data-flowing, and by passing behavioural tests; the browser-level checks passed in UAT.

---

_Verified: 2026-12-03T13:42:26Z_
_Verifier: Claude (gsd-verifier)_
