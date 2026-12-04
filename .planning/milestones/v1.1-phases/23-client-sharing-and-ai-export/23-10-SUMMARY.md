---
phase: 23-client-sharing-and-ai-export
plan: 10
subsystem: testing
tags: [knowledge, incidents, retrospectives, isolation, status-404, pest]
requires:
  - phase: 23-client-sharing-and-ai-export
    provides: "23-07 copy action on the view screens; 23-08 (same wave) 404 refusal in ViewKnowledgeArticle::mount() and hydrate()"
provides:
  - "Phase 21 incident, sub-page, hub and retrospective screen tests expecting 404 on the view screens and 403 on every other screen for a non-Admin"
affects: [23-09]
tech-stack:
  added: []
  patterns: ["Per-label expected status in a non-Admin URL loop (404 on view URLs, 403 elsewhere), no-text assertion kept for every entry"]
key-files:
  created: []
  modified:
    - tests/Isolation/IncidentAndRetrospectiveScreensTest.php
    - tests/Feature/Knowledge/IncidentScreensTest.php
    - tests/Feature/Knowledge/RetrospectiveScreensTest.php
    - tests/Feature/Knowledge/IncidentPagesTest.php
    - tests/Feature/Knowledge/IncidentHubSectionsTest.php
key-decisions:
  - "Followed R-23-10-1 as written; the three isolation loops share one helper that picks 404 for the labels 'incident hub', 'archived incident hub' and 'retrospective view'"
patterns-established:
  - "incidentAndRetrospectiveScreensAssertRefused(): status chosen per URL label, body returned for the no-text checks"
requirements-completed: [SEC-04, SHARE-04]
status: complete
commits: 2
plan_head_before: dbc28ba0211cea1c93877b575f9656cd65697922
plan_head_after: 9fd247807b659a3ce088f2c02f64dadd070aac26
actuals:
  tokens: 9000
  tasks: 2
  commits: 2
duration: 20min
completed: 2026-11-29
---

# Phase 23 Plan 10: Incident and retrospective screen tests follow the 404 rule Summary

**Five Phase 21 test files now pin 404 (not 403) for every non-Admin on the incident hub, archived hub, sub-page and retrospective view screens, while every other incident and retrospective screen and the post-mortem section components keep 403.**

## Accomplishments

- Isolation test: the three non-Admin URL-loop cases (Partner of the client, Partner without a client, user without a role) expect 404 on 'incident hub', 'archived incident hub' and 'retrospective view' and 403 on every other URL; every no-text assertion (incident number, canary texts) now applies to all three cases and all entries. Case count stays 7; Admin, guest, post-mortem component (403) and Partner project page cases untouched.
- IncidentScreensTest: hub URL 404, others 403, canary text absent; the Partner navigation case now states the Phase 23 rule (no Incidenty entry, no Znalosti group, exactly one ungrouped Znalosti item).
- RetrospectiveScreensTest: view URL 404, list/versions/version/compare 403.
- IncidentPagesTest: sub-page view URL 404 and the other four 403; mounted ViewIncidentPage and ViewIncident answer 404, EditIncidentPage, ListIncidentPageVersions, CompareIncidentPageVersions and ViewIncidentPageVersion 403; the sub-page count check is kept.
- IncidentHubSectionsTest: a Partner mounting the hub page gets 404, so the details dialog is unreachable.

## Task Commits

1. Task 1 (tracer): `0f1ec01c` - isolation test
2. Task 2: `9fd24780` - four Feature test files

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 1 - Bug] Red navigation case in IncidentScreensTest (from the wave brief, lesson 7)**
- **Issue:** 'gives a Partner with a client no Incidenty entry and no Znalosti group' asserted `not->toContain('Znalosti')` over all labels, red since 23-05 gave a Partner one ungrouped Znalosti item.
- **Fix:** The case now separates group labels from item labels: no 'Znalosti' group, no 'Incidenty' item, exactly one 'Znalosti' item.
- **Files modified:** tests/Feature/Knowledge/IncidentScreensTest.php
- **Commit:** 9fd24780

The user-without-role and Partner-without-client isolation loops previously had no no-text assertions; they now carry them (stricter, not looser).

**Process note:** a mistaken shell redirect aimed at the worktree's `.git` pointer file (intended for the commit ledger) was blocked by the permission system; `.git` was verified intact. No ledger file was written; `plan_head_before` above is the base commit given in the brief and `commits: 2` was counted from the log.

## Verification

Worktree only (CLAUDE.md): `php -l` clean on all five files, greps meet the acceptance counts (assertNotFound: isolation 1, IncidentScreens 5, RetrospectiveScreens 4, IncidentPages 8, IncidentHubSections 1; the old "with 403 on every incident ..." names gone; 7 `it(` cases in the isolation file), `scripts/check-sensitive.sh` clean, lefthook hook passed on both commits. Pint is not installed in the worktree. The Pest runs are not executed here and belong after the wave 4 merge with 23-08 in DDEV, one process, no `--parallel`. If any case fails there because a subclass refuses with another status, the defect is in 23-08's ViewKnowledgeArticle, not in these tests.

## Known Stubs

None.

## Threat Flags

None.

## Self-Check: PASSED

All five files exist and are committed (`0f1ec01c`, `9fd24780`).
