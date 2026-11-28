---
phase: 21-incidents-and-retrospectives
verified: 2026-11-28T12:00:00Z
status: human_needed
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
covered_digest: "v4:sha256:9b8b4880ece82ef47486a6be1a12e3222a5911bd47a3ad975b8bf92293c598a1"
behavior_unverified: 0
overrides_applied: 0
human_verification:
  - test: "Open an incident hub, then its description editor, and the retrospective edit screen (four editors). Type in each editor, use the toolbar and image paste in more than one editor."
    expected: "Every CodeMirror instance has its own state: typing, toolbar buttons and image insertion act only on the focused editor; saving keeps all four retrospective sections in the right place."
    why_human: "Several CodeMirror instances on one page are DOM and script behaviour; server tests prove the composed body, not the editor widgets."
  - test: "On the incident create screen and the details dialog, pick an occurrence time with the time-zone picker (e.g. a zone other than the browser zone) and save."
    expected: "The incident list and hub show the instant in the chosen zone; reopening the dialog shows the same wall-clock time and zone."
    why_human: "The zone picker is a browser widget; the stored instant (UTC) plus IANA zone is verified server-side only."
  - test: "Open an incident hub in a browser and scroll through the four lazy-loaded sections (causes, timeline, actions taken, follow-ups); add, edit and delete an entry inline in each."
    expected: "Each section loads on its own, inline add/edit/delete works without a full page reload, and a refresh of one section leaves the others intact."
    why_human: "Lazy Livewire embedding of four relation managers is a runtime rendering behaviour; tests assert the component tree, not a real browser load."
  - test: "From a follow-up on the hub press the action to create a task, then open the link shown on the follow-up. Also click the link in the resulting notification."
    expected: "The dialog is prefilled, a client-visibility warning appears for client-visible projects, the task opens from the link and from the notification, and editing the task afterwards does not change the follow-up."
    why_human: "Notification link navigation and dialog prefill are browser-only observables."
  - test: "On a project press Create retrospective, then press it again in a second browser tab opened before the first press."
    expected: "Both tabs end on the same single live retrospective (the label switches to Open retrospective); the overview block shows worked, billed, unbilled, estimate and difference with no rates or amounts, and Refresh updates the computation time."
    why_human: "Two-tab timing in a real browser; the concurrency guarantee itself is verified server-side (advisory lock plus partial unique index)."
---

# Phase 21: Incidents and Retrospectives Verification Report

**Phase Goal:** Admin documents incidents as numbered hubs with a structured, blameless post-mortem and hidden sub-pages, and records one fixed-format retrospective per project with a time overview from tracked time, both visible to Admin only.
**Verified:** 2026-11-28
**Status:** human_needed (all automated checks pass; five browser-only items remain)
**Re-verification:** No, initial verification

## Goal Achievement

### Observable Truths (ROADMAP Success Criteria)

| # | Truth | Status | Evidence |
|---|-------|--------|----------|
| 1 | Knowledge group lists General knowledge, Incidents, Retrospectives; incident gets next `INC-NNNN` with no gap or duplicate under concurrency; time with timezone, severity, status, affected system recorded and shown in the list | VERIFIED | `KnowledgeArticleResource` sort 10, `IncidentResource` sort 20, `RetrospectiveResource` sort 30, all via `InKnowledgeGroup`; group registered in `AdminPanelProvider::navigationGroups`. `ArticleKindColumns::INCIDENT_SEQUENCE = 'incident:all'` allocated through `SequenceAllocator` inside the creating transaction in `SaveArticle::createOfKind`. Migration adds partial unique index on `incident_number`, CHECKs for the six incident columns. `IncidentResource` table has number, title, occurred_at, severity, status, affected_system columns. `IncidentNumberConcurrencyTest` and `KnowledgeNavigationTest` pass in this run. |
| 2 | Hub records causes (hypothesis/confirmed/ruled out), timeline, actions taken, follow-ups with due date and status; one action turns a follow-up into a Kokpit task; later task changes do not alter the follow-up | VERIFIED | Four tables with kind-guarded composite FK and state CHECKs; four relation managers embedded as separate sections in `ViewIncident`; `CreateTaskFromFollowUp` copies title, description, due date once, keeps only `task_id` (FK `ON DELETE SET NULL`, partial unique index), locks hub then follow-up row so a second caller gets `alreadyLinked`. `IncidentFollowUpTaskTest` and `FollowUpTaskConcurrencyTest` pass. |
| 3 | Overview, report, changes, runbook, monitoring, tasks sub-pages open from the hub but never appear in article or incident lists | VERIFIED | `IncidentPageResource::getPages()` has no index route (view, edit, versions, compare, version only); general list is scoped to `kind = general`; `page_type` CHECK plus composite parent FK to an incident; `IncidentPagesTest`, `AddIncidentPageTest`, list-against-every-kind tests pass. |
| 4 | Create retrospective on a project opens a retrospective with the four fixed sections; pressing again, even from two tabs, opens the same live retrospective | VERIFIED | `ViewProject::retrospectiveAction` calls `CreateRetrospective`; the Action takes `pg_advisory_xact_lock` per project, returns the live one if present, else creates it with `RetrospectiveSections::compose` (four level-2 sections); partial unique index `knowledge_articles_one_live_retrospective` is the backstop. `CreateRetrospectiveTest` passes; two-tab browser timing under human items. |
| 5 | Retrospective shows time overview (worked, billed, unbilled, estimate vs actual) from tracked time with Refresh, without rates/prices/amounts and outside the Markdown body; a Partner sees no incident, sub-page, retrospective or overview anywhere | VERIFIED | `RetrospectiveOverviewBuilder` stores only whole-second figures from the unchanged `TimeTotals::forProject`; table has seconds columns and a sum CHECK, no money column (`IncidentTablesTest` "no column that could hold a rate"); blade view receives durations only; `RefreshRetrospectiveOverview` writes no version and no figure to the activity log. All resources are `Audience::AdminOnly`; the five new models are declared in `PartnerMatrix`; `IncidentVisibilityTest`, `IncidentAndRetrospectiveScreensTest` (Isolation) and `KnowledgeNavigationTest` Partner cases pass. |

**Score:** 5/5 truths verified (0 present but behaviour-unverified)

### Required Artifacts

| Artifact | Expected | Status | Details |
|----------|----------|--------|---------|
| `database/migrations/2026_11_28_000100_*` | Incident/sub-page/retrospective columns, CHECKs, one-live-retrospective index | VERIFIED | Present, substantive, applied (schema tests pass) |
| `database/migrations/2026_11_28_000200_*` | Cause, timeline, action, follow-up, overview tables | VERIFIED | Present, constraints enforced in DB |
| `Domain/Knowledge/Actions/SaveArticle::createOfKind` | Kind creation with INC number | VERIFIED | Wired to `ArticleKindColumns::resolve()` |
| `CreateRetrospective`, `RefreshRetrospectiveOverview`, `RetrospectiveOverviewBuilder` | Get-or-create, snapshot, refresh | VERIFIED | Wired to `ViewProject` and `RetrospectiveResource` |
| `CreateTaskFromFollowUp` | One task per follow-up | VERIFIED | Wired to the hub dialog |
| `IncidentResource`, `IncidentPageResource`, `RetrospectiveResource` + pages and relation managers | Screens | VERIFIED | Discovered by the panel, in Knowledge group |
| `resources/views/filament/knowledge/retrospective-overview.blade.php` | Overview block | VERIFIED | Durations only |

### Key Link Verification

| From | To | Via | Status |
|------|----|-----|--------|
| `ViewProject` retrospective Action | `CreateRetrospective` | Action handler, Admin re-check | WIRED |
| `CreateRetrospective` | `SaveArticle::createOfKind` and `RetrospectiveOverviewBuilder` | constructor injection | WIRED |
| `ViewIncident` | four relation managers | `Livewire::make` per section | WIRED |
| `CreateTaskFromFollowUp` | `CreateTask` | one call under hub and follow-up locks | WIRED |
| `RetrospectiveResource` view | overview blade | `View::make` with `overviewData()` | WIRED |
| Resources | `AdminPanelProvider` Knowledge group | `InKnowledgeGroup` | WIRED |

### Data-Flow Trace (Level 4)

| Artifact | Data | Source | Real data | Status |
|----------|------|--------|-----------|--------|
| Retrospective overview | worked/billed/unbilled/estimate | `TimeTotals::forProject` into `retrospective_time_overviews` | Yes | FLOWING |
| Incident list | number, time, severity, status, system | `knowledge_articles` query (kind incident) | Yes | FLOWING |
| Hub sections | causes, timeline, actions, follow-ups | own tables via relation managers | Yes | FLOWING |

### Behavioral Spot-Checks

| Behavior | Command | Result | Status |
|----------|---------|--------|--------|
| Phase 21 feature, isolation, concurrency and schema tests (10 files) | `ddev exec php -d memory_limit=1G vendor/bin/pest <files>` | 101 passed, 1045 assertions | PASS |
| Full suite (reported by caller, not re-run) | `pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency` | 8957 passed, 3 skipped (caller-reported) | NOT RE-RUN |

### Probe Execution

Step 7c: SKIPPED (no probes declared by the phase plans).

### Requirements Coverage

| Requirement | Source Plan | Description | Status | Evidence |
|-------------|-------------|-------------|--------|----------|
| INC-01 | 21-06 | Incident with metadata | SATISFIED | Create screen, columns, list (Truth 1) |
| INC-02 | 21-08, 21-11 | Causes, timeline, actions, follow-ups | SATISFIED | Truth 2 |
| INC-03 | 21-14, 21-16 | Hidden sub-pages ("searchable" clause belongs to Phase 22, SRCH-04) | SATISFIED | Truth 3 |
| INC-04 | 21-07 | `INC-NNNN` from the number sequences | SATISFIED | `SequenceAllocator`, concurrency test |
| INC-05 | 21-09, 21-13 | Follow-up creates a task one way | SATISFIED | `CreateTaskFromFollowUp` |
| INC-06 | 21-06, 21-11, 21-14 | Admin only | SATISFIED | AdminOnly rules, isolation tests |
| RETRO-01 | 21-01, 21-12 | Create button, one live retrospective | SATISFIED | Truth 4 |
| RETRO-02 | 21-03, 21-10, 21-15 | Four fixed sections | SATISFIED | `RetrospectiveSections`, four-field edit |
| RETRO-03 | 21-03, 21-04, 21-10, 21-12 | Time overview, Admin only, no money, outside the body, Refresh | SATISFIED | Truth 5 |
| RETRO-04 | 21-05, 21-16 | Admin only | SATISFIED | Partner sweep |
| NAV-01 | 21-12, 21-16 | Knowledge group with three entries | SATISFIED | Truth 1 |

All 11 requirement IDs appear in the PLAN frontmatter and in REQUIREMENTS.md. No orphaned requirements. (REQUIREMENTS.md still shows these as Pending; the orchestrator should tick them after this verification.)

### Anti-Patterns Found

No `TBD`, `FIXME` or `XXX` markers in the files touched by the phase. No stub patterns in the inspected artifacts. Open items from the advisory code review (21-REVIEW-DISPOSITION.md), none blocking a roadmap criterion:

| Finding | Severity | Impact |
|---------|----------|--------|
| WR-02 `affected_system` not scanned by the secret guard on create or details dialog | Warning | Hardening gap; no success criterion covers it. Recommend a follow-up. |
| WR-03 task title/description edited in the follow-up dialog are not scanned | Warning | Same; the dialog already warns on client-visible projects. |
| WR-04 `RestoreArticle` takes the retrospective lock before re-reading the row | Warning | Safe today per the review. |
| IN-01 to IN-05 | Info | Cosmetic or defensive. |

These are recorded as advisory, not gaps: ROADMAP success criteria and the phase requirements do not demand a secret scan on these fields.

### Human Verification Required

1. **Several CodeMirror editors** — open the incident description editor and the four-field retrospective editor; each instance must keep its own state (typing, toolbar, image insertion).
2. **Time-zone picker** — enter an occurrence time in a zone other than the browser's; list, hub and reopened dialog must agree.
3. **Lazy-loaded hub sections** — causes, timeline, actions and follow-ups load independently and support inline add, edit and delete.
4. **Follow-up to task and notification link** — dialog prefill, client-visibility warning, link and notification navigation; later task edits leave the follow-up unchanged.
5. **Retrospective two-tab press** — both tabs land on the same live retrospective; overview shows durations only; Refresh updates the computation time.

### Gaps Summary

No gaps. Every ROADMAP success criterion and all 11 requirement IDs are backed by existing, wired code with database-level enforcement and passing tests (101 tests re-run here; the caller reports the full suite, PHPStan level 8 and pint clean). The status is `human_needed` solely because five behaviours can only be judged in a browser.

---

_Verified: 2026-11-28_
_Verifier: Claude (gsd-verifier)_
