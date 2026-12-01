---
phase: 21-incidents-and-retrospectives
verified: 2026-12-01T10:00:00Z
status: passed
score: 5/5 must-haves verified
covered_files:
  - ".planning/phases/21-incidents-and-retrospectives/21-01-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-01-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-02-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-02-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-03-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-03-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-04-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-04-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-05-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-05-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-06-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-06-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-07-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-07-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-08-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-08-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-09-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-09-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-10-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-10-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-11-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-11-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-12-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-12-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-13-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-13-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-14-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-14-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-15-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-15-SUMMARY.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-16-PLAN.md"
  - ".planning/phases/21-incidents-and-retrospectives/21-16-SUMMARY.md"
  - "app/Domain/Knowledge/Actions/CreateRetrospective.php"
  - "app/Domain/Knowledge/Actions/CreateTaskFromFollowUp.php"
  - "app/Domain/Knowledge/Actions/RetrospectiveOverviewBuilder.php"
  - "app/Domain/Knowledge/Actions/SaveArticle.php"
  - "app/Filament/Resources/IncidentPageResource.php"
  - "app/Filament/Resources/IncidentResource.php"
  - "app/Filament/Resources/IncidentResource/Pages/ViewIncident.php"
  - "app/Filament/Resources/ProjectResource/Pages/ViewProject.php"
  - "app/Filament/Resources/RetrospectiveResource.php"
  - "app/Filament/Resources/RetrospectiveResource/Pages/ViewRetrospective.php"
  - "database/migrations/2026_11_28_000100_add_incident_and_retrospective_columns_to_knowledge_articles.php"
  - "database/migrations/2026_11_28_000200_create_incident_entry_and_time_overview_tables.php"
  - "resources/views/filament/knowledge/retrospective-overview.blade.php"
covered_digest: "v4:sha256:45d6b05a50dc6125286b78f35e9df912f0c341f1bfe9dde6bb964e565e207435"
behavior_unverified: 0
overrides_applied: 0
re_verification:
  previous_status: human_needed
  previous_score: 5/5
  gaps_closed: []
  gaps_remaining: []
  regressions: []
advisory:
  - finding: "The UAT gap G-21-6 asked for a regression assertion that the time-overview view carries a dark-mode override; none exists in tests/ (no test mentions the kokpit-ro- classes or the .dark override)."
    category: other
    reason: "The fix itself is present in the view; only the guard against a future regression is missing. Not a roadmap criterion."
    evidence_status: "none provided"
  - finding: "Open advisory review items WR-02 (affected_system not scanned by the secret guard), WR-03 (task title/description edited in the follow-up dialog not scanned), WR-04 and IN-01 to IN-05 remain open in 21-REVIEW-DISPOSITION.md."
    category: security
    reason: "No roadmap success criterion or requirement demands a secret scan on these fields; recorded as hardening follow-ups."
    evidence_status: "none provided"
---

# Phase 21: Incidents and Retrospectives Verification Report

**Phase Goal:** Admin documents incidents as numbered hubs with a structured, blameless post-mortem and hidden sub-pages, and records one fixed-format retrospective per project with a time overview from tracked time, both visible to Admin only.
**Verified:** 2026-12-01
**Status:** passed
**Re-verification:** Yes. The earlier report (2026-11-28, `human_needed`) was stale: covered sources changed afterwards. This pass re-reads the code as it is now (HEAD `aef4bc37`) and takes the completed UAT into account.

## What changed since the previous report

| Change | Origin | Effect on Phase 21 |
|--------|--------|--------------------|
| `retrospective-overview.blade.php`: scoped `<style>` block with a `.dark` override replaces fixed light-mode inline colours | commit `da8efcc9` (UAT gap G-21-6, fast fix) | Closes the only UAT issue. Layout stays inline, colours come from classes `kokpit-ro-muted`, `kokpit-ro-value`, `kokpit-ro-text` with dark variants. Still durations only. |
| `SaveArticle::update` returns a sharing-withdrawal flag (`wasShared`, `withdrawalOf`) | Phase 23 (sharing) | Touches `update()` only; `createOfKind()` and the INC allocation are unchanged. Incidents cannot be shared (DB CHECK `knowledge_articles_client_visible_general_check`). |
| `ViewRetrospective` header gains `copyMarkdownForAiAction()` | Phase 23 (AI export) | Additive; edit, archive and restore actions are unchanged. |
| Non-Admin gets 404 (not 403) on incident and retrospective view URLs, 403 on every other URL | Phase 23 (PD-23-17) | Stronger refusal; Phase 21's isolation tests were updated in step (`IncidentAndRetrospectiveScreensTest`, `IncidentScreensTest`, `RetrospectiveScreensTest`). Success criterion 5 still holds. |
| `aef4bc37`, `bf40e0ce` | UAT bookkeeping | `21-UAT.md` is complete: 6 of 6 passed, gap G-21-6 resolved. |

## Goal Achievement

### Observable Truths (ROADMAP Success Criteria)

| # | Truth | Status | Evidence |
|---|-------|--------|----------|
| 1 | Knowledge group lists General knowledge, Incidents and Retrospectives; an incident gets the next `INC-NNNN` (no gap or duplicate under concurrent creation) and records time with timezone, severity, status and affected system, all shown in the list | VERIFIED | `navigationSort` 10 / 20 / 30 on `KnowledgeArticleResource`, `IncidentResource`, `RetrospectiveResource`, all in the Knowledge group via `InKnowledgeGroup`. `SaveArticle::createOfKind` spreads `$kind->resolve()` into the insert; `ArticleKindColumns` allocates `incident:all` through `SequenceAllocator::next()` inside the creating transaction, after every refusable step. Migration `..._000100_...` has the partial unique index on `incident_number`, the six-column incident CHECK and its mirror null CHECK, severity, status and zone CHECKs. `IncidentResource` table columns: number, title, occurred_at, severity, incident_status, affected_system. `tests/Concurrency/IncidentNumberConcurrencyTest.php` (with worker script) and `KnowledgeNavigationTest` exist. |
| 2 | Hub records causes (hypothesis / confirmed / ruled out), timeline, actions taken, follow-ups with due date and status; one action turns a follow-up into a Kokpit task; later task changes do not change the follow-up | VERIFIED | Models `IncidentCause`, `IncidentTimelineEntry`, `IncidentAction`, `IncidentFollowUp` with own tables (migration `..._000200_...`, composite FK to kind incident); four relation managers under `IncidentResource/RelationManagers/`. `CreateTaskFromFollowUp` locks hub row then follow-up row, copies title, description and due date once via `CreateTask`, stores only `task_id` and `task_linked_at`; a second caller gets `alreadyLinked`. Activity row is content-free (ids only). Tests: `IncidentEntriesTest`, `IncidentHubSectionsTest`, `IncidentFollowUpTaskTest`, `FollowUpTaskDialogTest`, `tests/Concurrency/FollowUpTaskConcurrencyTest.php`. UAT tests 4 and 5 passed in a browser. |
| 3 | Overview, report, changes, runbook, monitoring and tasks sub-pages open from the hub but never appear in the article or incident lists | VERIFIED | `IncidentPageResource` is `AdminOnly` and declares no `index` route in `getPages()`. DB: `page_type` CHECK (six values), parent CHECK, composite FK `(parent_id, parent_kind)` to `UNIQUE (id, kind)`, page links CHECK (no client or project). `AddIncidentPage` action; tests `IncidentPagesTest`, `AddIncidentPageTest`, plus the list-against-every-kind sweep in plan 21-16. |
| 4 | Create retrospective on a project opens a retrospective with four fixed sections; pressing again, even from two tabs, opens the same live retrospective | VERIFIED | `ViewProject::retrospectiveAction` re-checks `RetrospectiveResource::canAccess()` and calls `CreateRetrospective`. The Action takes `pg_advisory_xact_lock(hashtextextended('retrospective:'||project))`, returns the live retrospective when present, otherwise creates it through `createOfKind` with `RetrospectiveSections::compose([])` and writes the first overview snapshot. Backstop: partial unique index `knowledge_articles_one_live_retrospective` plus the `retrospective_project_check`. Tests `CreateRetrospectiveTest`, `tests/Concurrency/RetrospectiveCreateConcurrencyTest.php` (separate-process worker). UAT test 6 (two tabs) passed. |
| 5 | Time overview (worked, billed, unbilled, estimate vs actual) from tracked time with Refresh, no rates, prices or amounts, outside the Markdown body; Partner, even of the project's own client, sees no incident, sub-page, retrospective or overview anywhere | VERIFIED | `RetrospectiveOverviewBuilder::write` stores whole seconds from the unchanged `TimeTotals::forProject` into `retrospective_time_overviews` (own table, seconds columns, no money column); the blade view only receives formatted durations. It is readable in dark mode after `da8efcc9` (scoped styles with `.dark` overrides; UAT re-verified by the user). All three resources and the five new models are admin-only (`AccessRule(Audience::AdminOnly)`, `DeniesPartners`), the DB forbids `client_visible` on any kind but general, and the Partner share scope (Phase 23) selects general articles only. `IncidentVisibilityTest`, `IncidentAndRetrospectiveScreensTest` and the Partner matrix cover Partner refusal (404 on view URLs, 403 elsewhere, hub section components refused when mounted directly). |

**Score:** 5/5 truths verified (0 present but behaviour-unverified)

### Requirements Coverage

Requirement IDs taken from the `requirements:` frontmatter of all 16 PLAN files, cross-referenced against REQUIREMENTS.md.

| Requirement | Source Plans | Description (REQUIREMENTS.md) | Status | Evidence |
|-------------|--------------|-------------------------------|--------|----------|
| INC-01 | 21-01, 21-06, 21-07 | Admin creates an incident with metadata (time with timezone, severity, status, affected system) | SATISFIED | Truth 1: create screen, DB CHECKs, list columns |
| INC-02 | 21-04, 21-08, 21-11 | Causes (hypothesis / confirmed / ruled out), timeline, actions taken, follow-ups with due date and status | SATISFIED | Truth 2: four tables, four relation managers, row Actions |
| INC-03 | 21-01, 21-02, 21-07, 21-14, 21-16 | Sub-pages hidden from listings (the "searchable" clause is proven in Phase 22 by SRCH-04) | SATISFIED | Truth 3: no index route, kind-scoped lists, DB CHECKs |
| INC-04 | 21-01, 21-06, 21-07 | `INC-NNNN` from the existing number sequences | SATISFIED | `SequenceAllocator` key `incident:all` inside the creating transaction; concurrency test |
| INC-05 | 21-04, 21-09, 21-13 | A follow-up can create a Kokpit task one way | SATISFIED | `CreateTaskFromFollowUp` (copy once, no back-reference) |
| INC-06 | 21-05, 21-06, 21-11, 21-14, 21-16 | Only Admin can see incidents | SATISFIED | Truth 5: admin-only rules, models, DB CHECK, Partner sweep |
| RETRO-01 | 21-01, 21-10, 21-12 | Create retrospective button; at most one live retrospective per project | SATISFIED | Truth 4: advisory lock plus partial unique index |
| RETRO-02 | 21-02, 21-03, 21-10, 21-15 | Four fixed sections | SATISFIED | `RetrospectiveSections::compose`, four-field edit screen (`EditRetrospectiveTest`) |
| RETRO-03 | 21-03, 21-04, 21-10, 21-12 | Time overview, Admin only, no rates, outside the body, Refresh | SATISFIED | Truth 5: separate snapshot table, durations only, `RefreshRetrospectiveOverview` |
| RETRO-04 | 21-05, 21-12, 21-16 | Only Admin can see retrospectives | SATISFIED | Truth 5 |
| NAV-01 | 21-03, 21-12, 21-16 | Knowledge group with General knowledge, Incidents and Retrospectives | SATISFIED | Truth 1 |

All 11 IDs appear in at least one PLAN and in REQUIREMENTS.md (traceability table maps each to Phase 21). No orphaned requirements. REQUIREMENTS.md still shows all 11 as `[ ]` / Pending; the orchestrator should tick them after this verification.

### Required Artifacts

| Artifact | Status | Details |
|----------|--------|---------|
| `database/migrations/2026_11_28_000100_*` | VERIFIED | Present and substantive: composite `UNIQUE (id, kind)`, incident, page and retrospective CHECKs, composite parent FK, partial unique indexes |
| `database/migrations/2026_11_28_000200_*` | VERIFIED | Entry tables and the overview snapshot table with kind-guarded composite FKs |
| `Actions/SaveArticle::createOfKind` | VERIFIED | Substantive and wired to `ArticleKindColumns::resolve()` and `SequenceAllocator` |
| `Actions/CreateRetrospective`, `RetrospectiveOverviewBuilder`, `RefreshRetrospectiveOverview` | VERIFIED | Wired from `ViewProject` and `RetrospectiveResource` |
| `Actions/CreateTaskFromFollowUp` | VERIFIED | Wired from the hub dialog; locks and `alreadyLinked` branch present |
| `IncidentResource`, `IncidentPageResource`, `RetrospectiveResource` with pages and relation managers | VERIFIED | Present, admin-only, in the Knowledge group |
| `resources/views/filament/knowledge/retrospective-overview.blade.php` | VERIFIED | Durations only; dark-mode overrides present |

### Key Link Verification

| From | To | Via | Status |
|------|----|-----|--------|
| `ViewProject` retrospective Action | `CreateRetrospective` | Action handler with Admin re-check (`/livewire/update` is public) | WIRED |
| `CreateRetrospective` | `SaveArticle::createOfKind`, `RetrospectiveOverviewBuilder` | constructor injection | WIRED |
| `ArticleKindColumns` | `SequenceAllocator` (`incident:all`) | `resolve()` inside the creating transaction | WIRED |
| `CreateTaskFromFollowUp` | `CreateTask` | one call under hub and follow-up locks | WIRED |
| `ViewIncident` | four relation managers | one embedded section each | WIRED |
| `RetrospectiveResource` view | overview blade | overview data of the snapshot row | WIRED |
| Resources | Knowledge navigation group | `InKnowledgeGroup`, sort 10 / 20 / 30 | WIRED |

### Data-Flow Trace (Level 4)

| Artifact | Data | Source | Real data | Status |
|----------|------|--------|-----------|--------|
| Retrospective overview | worked / billed / unbilled / non-billable / estimate | `TimeTotals::forProject` into `retrospective_time_overviews` | Yes | FLOWING |
| Incident list | number, time, severity, status, system | `knowledge_articles` query (kind incident) | Yes | FLOWING |
| Hub sections | causes, timeline, actions, follow-ups | own tables via relation managers | Yes | FLOWING |

### Behavioral Spot-Checks

Step 7b: SKIPPED by instruction. The orchestrator runs the full suite separately in DDEV; this pass did not run Pest, PHPStan or migrations. Behaviour-dependent invariants (concurrency, gap-free numbers, exactly-once task, one live retrospective) have named test files in `tests/Concurrency/` and `tests/Feature/Knowledge/`, and the browser-only parts passed in UAT.

### Probe Execution

Step 7c: SKIPPED (the phase plans declare no probes).

### Anti-Patterns Found

No `TBD`, `FIXME` or `XXX` markers in the Phase 21 source files, migrations or the overview view. No stub patterns in the inspected artifacts. Open advisory items from `21-REVIEW-DISPOSITION.md` (none blocks a success criterion):

| Item | Severity | Impact |
|------|----------|--------|
| WR-02 `affected_system` not scanned by the secret guard on create or in the details dialog | Warning | Hardening gap, no criterion covers it |
| WR-03 task title and description edited in the follow-up dialog are not scanned | Warning | Same; the dialog warns on client-visible projects |
| WR-04 `RestoreArticle` takes the retrospective lock before re-reading the row | Warning | Safe today per the review |
| IN-01 to IN-05 | Info | Cosmetic or defensive |
| No regression test for the dark-mode override of the overview view (asked for in UAT gap G-21-6) | Info | Fix is in place; only the guard is missing |

### Human Verification Required

None outstanding. The five browser-only items of the previous report (several CodeMirror editors, time-zone picker, lazy-loaded hub sections with inline CRUD, follow-up to task with notification link, two-tab retrospective press with time overview) are covered by `21-UAT.md` tests 2 to 6, all `pass`. The one issue found (unreadable overview in dark mode) was fixed in `da8efcc9` and re-verified by the user. Test 1 (cold start) also passed.

### Gaps Summary

No gaps. Every ROADMAP success criterion and all 11 requirement IDs are backed by existing, wired code with database-level enforcement. The post-verification changes (dark-mode view fix, Phase 23 sharing and 404 refusal) do not weaken any Phase 21 truth. The status is `passed`: the human-verification list is empty because UAT completed with 6 of 6 passed.

---

_Verified: 2026-12-01_
_Verifier: Claude (gsd-verifier)_
