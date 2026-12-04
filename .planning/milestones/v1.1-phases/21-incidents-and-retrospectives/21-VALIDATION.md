---
phase: "21"
slug: incidents-and-retrospectives
status: draft
nyquist_compliant: false
wave_0_complete: false
created: "2026-11-27"
---

# Phase 21 — Validation Strategy

> Per-phase validation contract for feedback sampling during execution.

---

## Test Infrastructure

| Property | Value |
|----------|-------|
| **Framework** | Pest ^5.3 on PHPUnit 13, Larastan level 8, Pint |
| **Config file** | `phpunit.xml`, `tests/Pest.php` (suites Unit, Arch, Feature, Isolation, Concurrency, Audit) |
| **Quick run command** | `ddev exec vendor/bin/pest tests/Feature/Knowledge/<File>Test.php` |
| **Full suite command** | `ddev exec php -d memory_limit=1G vendor/bin/pest --testsuite=Unit,Arch,Feature,Isolation,Concurrency` plus `ddev exec vendor/bin/pest --testsuite=Audit` (no `--parallel`) |
| **Estimated runtime** | ~600 seconds (full suite) |

---

## Sampling Rate

- **After every task commit:** in a worktree only Pint and `php -l`/grep gates; after merge, the single relevant test file in DDEV
- **After every plan wave:** `pest --testsuite=Arch,Unit` plus the wave's Feature files and the Schema tests
- **Before `/gsd-verify-work`:** full suite and Audit suite green, then `phpstan analyse` and `scripts/check-sensitive.sh`
- **Max feedback latency:** 600 seconds

---

## Per-Task Verification Map

Test files as the plans create or extend them (updated 2026-11-28 after the plan revision; plan numbers are the revised ones).

| Req | Behavior | Test Type | Automated Command | Plan | File Exists |
|-----|----------|-----------|-------------------|------|-------------|
| INC-01 | Schema: kind-conditional CHECKs, composite parent FK, UNIQUE (id, kind), client_visible only on general | schema | `pest tests/Feature/Schema/KnowledgeTablesTest.php` | 21-01 | extend |
| INC-01, INC-04 | createOfKind stores incident metadata and INC-NNNN; a refused save takes no number | feature | `pest tests/Feature/Knowledge/SaveArticleKindsTest.php` | 21-01 | ❌ W0 |
| INC-01 | Metadata validation, DST gap/overlap, far zone, zone-marked display | feature | `pest tests/Feature/Knowledge/IncidentDetailsTest.php` | 21-01 | ❌ W0 |
| INC-01, INC-06 | Create screen, list in the incident zone, hub, edit, versions; Partner 403 | feature | `pest tests/Feature/Knowledge/IncidentScreensTest.php` | 21-06 | ❌ W0 |
| INC-02, INC-05, RETRO-03 | Entry and overview tables, composite kind FKs, task SET NULL, no money column | schema | `pest tests/Feature/Schema/IncidentTablesTest.php` | 21-04 | ❌ W0 |
| INC-06, RETRO-04 | Five models declared, canary rows of every new kind | isolation + arch | `pest tests/Arch/ModelDeclarationTest.php tests/Isolation/CanaryRegistryTest.php tests/Audit/ChannelMatrixTest.php` | 21-05 | extend |
| INC-04 | Gap-free unique INC-NNNN under parallel creation, rollback gives the number back | concurrency | `pest tests/Concurrency/IncidentNumberConcurrencyTest.php` (+ `incident-worker.php`) | 21-07 | ❌ W0 |
| INC-01 | Metadata change without a version | feature | `pest tests/Feature/Knowledge/UpdateIncidentDetailsTest.php` | 21-07 | ❌ W0 |
| INC-03 | Empty sub-page of any type, title from the type | feature | `pest tests/Feature/Knowledge/AddIncidentPageTest.php` | 21-07 | ❌ W0 |
| INC-02 | Row add/change/remove, content-free activity, IDOR, archived hub | feature | `pest tests/Feature/Knowledge/IncidentEntriesTest.php` | 21-08 | ❌ W0 |
| INC-02 | Secret guard on row texts (PD-1) | feature | `pest tests/Feature/Knowledge/IncidentEntryGuardTest.php` | 21-08 | ❌ W0 |
| INC-05 | Follow-up to task once, decoupled, SET NULL recovery, no incident context | feature + concurrency | `pest tests/Feature/Knowledge/IncidentFollowUpTaskTest.php tests/Concurrency/FollowUpTaskConcurrencyTest.php` | 21-09 | ❌ W0 |
| RETRO-01, RETRO-02 | Get-or-create with four empty sections, one version, one overview | feature | `pest tests/Feature/Knowledge/CreateRetrospectiveTest.php` | 21-10 | ❌ W0 |
| RETRO-03 | Overview from the unchanged TimeTotals, Refresh without a version, no figure in body/versions/activity | feature | `pest tests/Feature/Knowledge/RetrospectiveTimeOverviewTest.php` | 21-10 | ❌ W0 |
| RETRO-01 | Restore refused while another is live; parallel creators leave one live row | feature + concurrency | `pest tests/Feature/Knowledge/RestoreRetrospectiveTest.php tests/Concurrency/RetrospectiveCreateConcurrencyTest.php` | 21-10 | ❌ W0 |
| RETRO-02 | Compose/parse round trip, heading injection, unclosed fence, locate | unit | `pest tests/Unit/Knowledge/RetrospectiveSectionsTest.php` | 21-03 | ❌ W0 |
| NAV-01 | Czech copy pinned, headings equal the lang labels | feature | `pest tests/Feature/Knowledge/KnowledgeLangTest.php` | 21-03 | extend |
| INC-02, INC-06 | Hub sections in D-06 order, guard dialogs, metadata dialog | feature | `pest tests/Feature/Knowledge/IncidentHubSectionsTest.php` | 21-11 | ❌ W0 |
| RETRO-01, RETRO-03, RETRO-04 | Project button, retrospective list and view, overview with Refresh, restore refusal | feature | `pest tests/Feature/Knowledge/RetrospectiveScreensTest.php` | 21-12 | ❌ W0 |
| INC-05 | Follow-up task dialog, warning, link states | feature | `pest tests/Feature/Knowledge/FollowUpTaskDialogTest.php` | 21-13 | ❌ W0 |
| INC-03, INC-06 | Sub-page screens, hub grouping, breadcrumb, Partner 403 | feature | `pest tests/Feature/Knowledge/IncidentPagesTest.php` | 21-14 | ❌ W0 |
| RETRO-02 | Four-field edit screen, refusals, guard mapping, images | feature | `pest tests/Feature/Knowledge/EditRetrospectiveTest.php` | 21-15 | ❌ W0 |
| NAV-01 | Knowledge group with three entries in order, no global search | feature | `pest tests/Feature/Knowledge/KnowledgeNavigationTest.php` | 21-16 | ❌ W0 |
| INC-03 | Every list against every kind | feature | `pest tests/Feature/Knowledge/KnowledgeKindListsTest.php` | 21-16 | ❌ W0 |
| INC-06, RETRO-04 | Partner sweep over rows, Actions, URLs, components, own project page | isolation | `pest tests/Isolation/IncidentVisibilityTest.php tests/Isolation/IncidentAndRetrospectiveScreensTest.php` | 21-16 | ❌ W0 |
| All | Page reuse rules, seams | arch | `pest tests/Arch/KnowledgePageReuseTest.php tests/Arch/KnowledgeSeamTest.php` | 21-02 | ❌ W0 / extend |
| All | Partner matrix, channel matrix and access audit | audit | `pest --testsuite=Audit` (once per wave and at the phase gate, never per task) | every wave | extend |

*Status: ⬜ pending*

---

## Wave 0 Requirements

- [ ] `tests/Support/KnowledgeFixtures.php` — `incident()`, `incidentPage()`, `retrospective()` and the incident defaults of `article()` (21-01)
- [ ] `tests/Concurrency/incident-worker.php` (21-07), `followup-task-worker.php` (21-09), `retrospective-worker.php` (21-10)
- [ ] Canary rows and declarations so the Isolation and Audit suites know the new models (21-05)

---

## Manual-Only Verifications

| Behavior | Requirement | Why Manual | Test Instructions |
|----------|-------------|------------|-------------------|
| Zone-aware time picker | INC-01 | Alpine state of the picker | `<human-check>` of 21-06 Task 1 |
| Hub layout with four embedded sections and dialogs | INC-02 | Several Livewire components on one page (A3) | `<human-check>` of 21-11 Task 3 |
| Time overview readability and the running-timer note | RETRO-03 | Visual, PD-2 limitation judged on real data | `<human-check>` of 21-12 Task 2 |
| Follow-up task dialog warning and row states | INC-05 | Live warning on project change | `<human-check>` of 21-13 Task 2 |
| Sub-page grouping, breadcrumb, sub-navigation | INC-03 | Navigational | `<human-check>` of 21-14 Task 3 |
| Four-editor retrospective screen with images | RETRO-02 | Several CodeMirror editors (A4), no JS test tooling | `<human-check>` of 21-15 Task 3 |

---

## Validation Sign-Off

- [ ] All tasks have `<automated>` verify or Wave 0 dependencies
- [ ] Sampling continuity: no 3 consecutive tasks without automated verify
- [ ] Wave 0 covers all MISSING references
- [ ] No watch-mode flags
- [ ] Feedback latency < 600s
- [ ] `nyquist_compliant: true` set in frontmatter

**Approval:** pending
