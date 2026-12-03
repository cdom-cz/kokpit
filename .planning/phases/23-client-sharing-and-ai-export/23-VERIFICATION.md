---
phase: 23-client-sharing-and-ai-export
verified: 2026-11-29T12:00:00Z
status: human_needed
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
  - "app/Domain/Knowledge/Actions/SaveArticle.php"
  - "app/Domain/Knowledge/Actions/ShareArticle.php"
  - "app/Domain/Knowledge/Actions/StopSharingArticle.php"
  - "app/Domain/Knowledge/Export/ArticleMarkdownExport.php"
  - "app/Domain/Knowledge/Models/KnowledgeArticle.php"
  - "app/Domain/Knowledge/Models/KnowledgeArticleImage.php"
  - "app/Domain/Knowledge/Policies/KnowledgeArticleImagePolicy.php"
  - "app/Domain/Knowledge/Policies/KnowledgeArticlePolicy.php"
  - "app/Filament/Partner/Resources/PartnerKnowledgeResource.php"
  - "app/Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php"
  - "app/Filament/Resources/KnowledgeArticleResource/Pages/ViewKnowledgeArticle.php"
  - "app/Http/Controllers/KnowledgeAttachmentController.php"
  - "resources/views/errors/500.blade.php"
  - "tests/Audit/KnowledgeCanaryAuditTest.php"
covered_digest: "v4:sha256:319f5532c31cb80e5be1fa6a5f5909b6182c329b8dc4ce5ceb5f3cf11d43360a"
behavior_unverified: 0
overrides_applied: 0
human_verification:
  - test: "On a fictional general article, open the Copy as Markdown for AI modal, press the copy button and paste into a plain text editor"
    expected: "The pasted text equals the preview exactly (front matter, blank line, body unchanged); the success notification is shown"
    why_human: "navigator.clipboard.writeText runs in the browser; Pest cannot exercise the clipboard or the Alpine click handler"
  - test: "Open a sensitive article (fictional) in the Admin panel and hover, then keyboard-focus, the Copy as Markdown for AI header button"
    expected: "The button is visible but greyed out and cannot be opened; the tooltip with the reason appears on hover and on focus"
    why_human: "Tests prove disabled state and tooltip text on the Action; the visual greying and tooltip reveal are browser rendering"
  - test: "As a fictional Partner with a client, open Znalosti (list and detail) in light and dark mode"
    expected: "Three columns (Nazev, Projekt, Zmeneno), title filter above the table, long title clamped with tooltip, muted meta line under the heading, body card styled like the Admin view, an image of the shared article renders; no folder, tag, version, count or action visible"
    why_human: "Visual appearance and theme rendering (harvested from the human-check blocks of plans 23-05 and 23-07)"
---

# Phase 23: Client Sharing and AI Export Verification Report

**Phase Goal:** Admin shares selected general articles with the client they belong to, a Partner reads exactly those and nothing else, and any non-sensitive article can be taken out as canonical AI-readable Markdown.
**Verified:** 2026-11-29
**Status:** human_needed
**Re-verification:** No, initial verification

## Goal Achievement

### Observable Truths (ROADMAP success criteria)

| # | Truth | Status | Evidence |
|---|-------|--------|----------|
| 1 | Admin shares a general client-linked article after a confirmation dialog; switch not offered without client link, for incidents, sub-pages, retrospectives, sensitive; marking a shared article sensitive withdraws sharing | VERIFIED | `ShareArticle::canBeShared()` (kind General, client_id set, not sensitive, not trashed) gates both the header action visibility (`ArticleScreens::shareAction`, `requiresConfirmation`, dialog names the client) and the locked-row recheck in `ShareArticle::handle` (`SharingNotAllowed`). Policy `share` is false for every Partner. The model `saving` hook in `KnowledgeArticle::booted()` sets `client_visible=false` when a shared stored row becomes sensitive or its `client_id` changes, so every writer is covered and the DB CHECK is never the error path; `SaveArticle::withdrawalOf` reports the reason to `EditKnowledgeArticle` and `ManagesVersionActions` (restore) via `SharingWithdrawalNotification`. `ShareActionScreenTest` passes (hidden for no client, sensitive, incident hub/page, Partner). |
| 2 | Partner sees a flat, read-only list of own client's shared articles (no folders, tags, versions, edit), opens each incl. images; project-linked article only while project visible | VERIFIED | `KnowledgeArticle::constrainForPartner()` is the single rule: client_id = own client, client_visible, kind general, not sensitive, deleted_at null, project null or in scoped `Project::query()`, client not archived. `PartnerKnowledgeResource` does not override `getEloquentQuery()`, has three columns, one title filter, no actions, simple pagination (no count), view page renders body through the one renderer with the article's own images only. `KnowledgeAttachmentController` serves a Partner the image only when `Gate view` on the article (scoped re-query) passes, otherwise uniform 404; `KnowledgeArticleImage::constrainForPartner` follows the article scope. |
| 3 | Partner audit extended with knowledge canaries for every visibility state passes: never sees sensitive, unshared, incident, sub-page, retrospective, version history, or another client's article through any screen, search, image, route or component | VERIFIED | `tests/Audit/KnowledgeCanaryAuditTest.php` plus `SharedKnowledgeVisibilityTest`, `KnowledgeScreensTest`, `IncidentAndRetrospectiveScreensTest`, `PartnerMatrix` rows (`KnowledgeArticle`, `KnowledgeArticleImage` Partner-visible via scope; `share`/`export` false; Admin knowledge resources `partner => false`; versions/folders/redactions closed). Re-ran the audit and the sharing, export and copy-action files in DDEV: 70 passed, 9319 assertions. Full Pest suite (10191 passed, 3 skipped) and PHPStan reported green on the merged branch. |
| 4 | Every non-sensitive article has a canonical export: YAML front matter then the original Markdown body unchanged; Copy as Markdown for AI copies exactly that text | VERIFIED (clipboard step is human) | `ArticleMarkdownExport::handle` returns `"---\n".Yaml::dump(metadata)."---\n\n".$article->body_md`; fixed key order, names instead of ids, optional keys dropped, no flags in the dump (no block-scalar breakout). `symfony/yaml` is in `require` (composer.json line 45). The action fills a read-only textarea from this same exporter and the copy button writes `$wire.mountedActions[0].data.markdown`, i.e. the server text. The browser clipboard write itself is a human item. |
| 5 | A sensitive article is left out of every export: action visible but disabled (D-17); direct export request refused | VERIFIED | `copyMarkdownForAiAction`: `disabled(... $record->sensitive)` with a tooltip; `ArticleMarkdownExport::handle` checks the `export` ability first (not found for every non-Admin) and then throws `SensitiveArticleNotExportable` for a sensitive article; the fill catches it, notifies and halts so no text reaches the component. No export route or download exists. ROADMAP criterion 5 already carries the D-17 wording. Greyed look and tooltip display is a human item. |

**Score:** 5/5 truths verified (0 present, behavior-unverified; 3 human items remain)

### Documented Deviation (accepted, not a gap)

Plans 23-08 and 23-09 worded the Partner refusal on the Admin view screens as 404 for every non-Admin. Actual behaviour: the four export-path view screens (`ViewKnowledgeArticle` and its subclasses `ViewIncident`, `ViewIncidentPage`, `ViewRetrospective`) abort 404 in `mount()` and `hydrate()` for a Partner with a client, while a Partner without a client and a user without a role are refused with 403 by the panel before the page runs. This leaks nothing (no title, body or number in either response) and is pinned by the tests (commit 7f3c4a26). It strengthens, not weakens, SHARE-04 and SEC-04. The other Admin knowledge screens (list, create, edit, versions, version, compare, search page) stay 403 (`abort_unless(canAccess(), 403)` verified in each page).

### Required Artifacts

| Artifact | Expected | Status | Details |
|----------|----------|--------|---------|
| `app/Domain/Knowledge/Models/KnowledgeArticle.php` | Partner share scope, withdrawal hook | VERIFIED | `constrainForPartner` and `saving` hook present, substantive, wired through `IsolatesPartners`/`PartnerScope` |
| `app/Domain/Knowledge/Models/KnowledgeArticleImage.php` | Image scope following the article scope | VERIFIED | `whereIn(article_id, KnowledgeArticle::query()->select(id))` |
| `KnowledgeArticlePolicy.php`, `KnowledgeArticleImagePolicy.php` | viewAny/view for Partner, share/export Admin only | VERIFIED | `view` re-asks the scoped query; share/export false |
| `app/Domain/Knowledge/Actions/ShareArticle.php`, `StopSharingArticle.php`, `SharingWithdrawal.php` | Locked-row share write, withdrawal reasons | VERIFIED | Gate `share`, `lockForUpdate`, eligibility rechecked; used by `ArticleScreens` |
| `app/Domain/Knowledge/Export/ArticleMarkdownExport.php` | Canonical export | VERIFIED | Used by the copy action and tests |
| `app/Filament/Partner/Resources/PartnerKnowledgeResource.php` + Pages | Partner list and detail | VERIFIED | Registered in matrix and navigation; `canAccess` requires a client |
| `app/Http/Controllers/KnowledgeAttachmentController.php` | Partner image access via policy, uniform 404 | VERIFIED | Order of checks documented and implemented |
| `resources/views/errors/500.blade.php`, `503.blade.php` | Czech load-failure state | VERIFIED | Standalone, no exception data, `{{ }}` output only |
| `lang/cs/knowledge.php` | Phase copy | VERIFIED | Keys for sharing, export, partner, load_failed present; copy-modal Czech-key test passes |

### Key Link Verification

| From | To | Via | Status |
|------|----|-----|--------|
| `ViewKnowledgeArticle::getHeaderActions` | `shareAction`, `stopSharingAction`, `copyMarkdownForAiAction` | static resource calls | WIRED |
| `ViewIncident`/`ViewIncidentPage` | copy action | `parent::getHeaderActions()` | WIRED |
| `ViewRetrospective` | copy action | `RetrospectiveResource::copyMarkdownForAiAction()` | WIRED |
| `copyMarkdownForAiAction.fillForm` | `ArticleMarkdownExport` | `app(...)->handle(actor, id)` after `abort_unless(canAccess(), 404)` | WIRED |
| `SaveArticle` / `RestoreVersion` | warning to Admin | `SaveResult::withdrawn` to `SharingWithdrawalNotification` (Edit page and version restore) | WIRED |
| `PartnerKnowledgeResource` | scope | default `getEloquentQuery()` through `PartnerScope` to `constrainForPartner` | WIRED |
| `KnowledgeAttachmentController` | policy/scope | `Gate view` on article | WIRED |

### Data-Flow Trace (Level 4)

| Artifact | Data | Source | Real data | Status |
|----------|------|--------|-----------|--------|
| Partner Znalosti list | table rows | scoped Eloquent query on `knowledge_articles` | Yes | FLOWING |
| Partner detail | body HTML | `KnowledgeMarkdown::render(body_md, ArticleImages::forBody)` | Yes | FLOWING |
| Copy modal textarea | `markdown` | `ArticleMarkdownExport::handle` (DB read) | Yes | FLOWING |

### Behavioral Spot-Checks

| Behavior | Command | Result | Status |
|----------|---------|--------|--------|
| Canary audit, shared visibility, export, copy action, share action screens | `ddev exec php -d memory_limit=1G vendor/bin/pest` on the five files | 70 passed (9319 assertions) | PASS |
| Full suite and PHPStan | reported by the caller on the merged branch | 10191 passed, 3 skipped; PHPStan green | PASS (not re-run) |
| Repo hygiene | `scripts/check-sensitive.sh` | clean | PASS |

### Probe Execution

Step 7c: SKIPPED (no probes declared by the phase).

### Requirements Coverage

Every ID in the phase's requirement list appears in at least one PLAN frontmatter `requirements:` field and in REQUIREMENTS.md mapped to Phase 23. No orphaned requirement.

| Requirement | Source Plans | Description | Status | Evidence |
|-------------|--------------|-------------|--------|----------|
| SHARE-01 | 23-02, 23-03, 23-04 | Admin shares a general article with its client via a switch (confirmation dialog) | SATISFIED | `shareAction`/`stopSharingAction`, `ShareArticle`, withdrawal hook |
| SHARE-02 | 23-01, 23-02, 23-05, 23-06 | Partner sees only shared articles of own client, read-only flat list | SATISFIED | `constrainForPartner`, `PartnerKnowledgeResource` |
| SHARE-03 | 23-01, 23-05 | Project-linked article visible only when the project is visible to the client | SATISFIED | project clause in `constrainForPartner` goes through the scoped `Project::query()` |
| SHARE-04 | 23-01, 23-02, 23-05, 23-06, 23-08, 23-09, 23-10 | Partner never sees sensitive, incidents, retrospectives, versions or another client's data (Partner audit) | SATISFIED | Canary audit, route walk, matrix, 404/403 pins |
| SEC-04 | 23-01, 23-02, 23-03, 23-04, 23-07, 23-08, 23-09, 23-10 | Sensitive article cannot be shared and is excluded from exports | SATISFIED | `canBeShared`, DB CHECK backstop plus saving hook, exporter refusal, disabled action |
| AI-01 | 23-07 | Canonical AI-readable export (YAML front matter plus original Markdown) | SATISFIED | `ArticleMarkdownExport` |
| AI-02 | 23-02, 23-07, 23-08 | Copy as Markdown for AI action exists | SATISFIED (clipboard is human) | `copyMarkdownForAiAction` on all four view screens |

### Anti-Patterns Found

None. No TBD/FIXME/XXX/TODO/HACK markers in the files modified by the phase; no stubs; no migration was added by this phase (latest migration belongs to Phase 22).

### Human Verification Required

1. **Clipboard copy of the export.** Test: open the Copy as Markdown for AI modal on a fictional article, press the copy button, paste into a text editor. Expected: pasted text equals the preview exactly. Why human: browser clipboard API.
2. **Greyed button with tooltip on a sensitive article.** Test: hover and keyboard-focus the button on a fictional sensitive article. Expected: visible, greyed, not openable, tooltip with reason. Why human: visual rendering.
3. **Visual check of the Partner Znalosti screens** in light and dark mode (list, detail, image rendering). Why human: visual appearance.

### Bookkeeping Notes (not gaps)

- `.planning/REQUIREMENTS.md` still shows the seven IDs as `[ ]` / "Pending" and `ROADMAP.md` still shows the Phase 23 plans unchecked. Update both when the phase is closed after the human items pass.

### Gaps Summary

No gaps. All five roadmap success criteria are backed by code that exists, is substantive, wired and data-flowing, and by passing tests. The only open items are three browser-level checks, so the status is `human_needed`.

---

_Verified: 2026-11-29_
_Verifier: Claude (gsd-verifier)_
