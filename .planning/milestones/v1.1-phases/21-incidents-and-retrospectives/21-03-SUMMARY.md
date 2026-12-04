---
phase: 21-incidents-and-retrospectives
plan: 03
subsystem: knowledge
tags: [lang, czech-copy, markdown, commonmark, retrospective]
status: complete

requires:
  - phase: 18-knowledge-base
    provides: MarkdownNormaliser CommonMark environment, ArticleKind label style, KnowledgeLangTest pinning style
provides:
  - "Czech copy of all Phase 21 screens under English keys (knowledge.incidents, incident_entries, follow_up_task, incident_pages, retrospectives, overview)"
  - "Labels of the five new enums (incident_severity, incident_status, incident_page_type, cause_state, follow_up_status)"
  - "Six activity event labels and six knowledge_article attribute labels"
  - "RetrospectiveSections (KEYS, HEADINGS, static compose/parse/locate) and InvalidRetrospectiveSection"
affects: [21-01, 21-04, 21-10, 21-15, incident screens, retrospective screens]

actuals:
  tokens: 14000
  tasks: 2
  commits: 2
plan_head_before: 4ee6cfd8145f4d2e99778f6c10203e7b832d7aaf
plan_head_after: e27b46dc87ea7932e23d72ee3eb70e29bf50b3fb

tech-stack:
  added: []
  patterns:
    - "Stored-data headings are class constants pinned to lang strings by a language test, not translated at runtime"
    - "Pure static support class with a lazily built CommonMark parser (same environment as MarkdownNormaliser)"

key-files:
  created:
    - app/Domain/Knowledge/Support/RetrospectiveSections.php
    - app/Domain/Knowledge/Exceptions/InvalidRetrospectiveSection.php
    - tests/Unit/Knowledge/RetrospectiveSectionsTest.php
  modified:
    - lang/cs/knowledge.php
    - lang/cs/enums.php
    - lang/cs/kokpit.php
    - tests/Feature/Knowledge/KnowledgeLangTest.php

key-decisions:
  - "RetrospectiveSections methods are static (later plans 21-10 and 21-15 call RetrospectiveSections::compose/parse/locate directly)"
  - "Unclosed fences are detected per section with the CommonMark parser, so an unclosed fence in the last section is refused too"
  - "Any level-2 heading in a section other than the four fixed ones is refused with reason heading"
  - "ALIASES constant is the hook for a later reworded heading; empty today"

patterns-established:
  - "Copy contract: one plan owns every string of a phase, a pinned dataset in KnowledgeLangTest fails on drift"

requirements-completed: [NAV-01, RETRO-02, RETRO-03]

duration: 35min
completed: 2026-11-28
---

# Phase 21 Plan 03: Czech copy and retrospective sections Summary

Every Czech string of Phase 21 now lives in lang/cs under English keys and is pinned by KnowledgeLangTest, and RetrospectiveSections composes the four fixed retrospective sections into one Markdown body and parses them back without losing text.

## Accomplishments

- Task 1 (tracer): added the `incidents`, `incident_entries`, `follow_up_task`, `incident_pages`, `retrospectives` and `overview` sections to `lang/cs/knowledge.php` exactly as ruled in R-21-03-1, the five enum label sets to `lang/cs/enums.php`, the six activity events and six attribute labels to `lang/cs/kokpit.php`. KnowledgeLangTest pins every key with its exact wording (dataset `phase 21 copy`), checks that the six sections contain no key beyond the pinned table, checks the enum labels through `getLabel()`, checks that no overview string mentions Kč, sazb, cen or částk (D-18), and pins `RetrospectiveSections::HEADINGS` to `knowledge.retrospectives.sections.*` in key order.
- Task 2 (TDD): `RetrospectiveSections` with `KEYS`, `HEADINGS`, `compose()`, `parse()` and `locate()`, and `InvalidRetrospectiveSection` (public readonly `section` and `reason`, fixed message). The test file holds 21 tests (round trip, normaliser stability, heading / fence / NUL refusals, lossless parse of damaged bodies, line location).

## Task Commits

1. Task 1: `dd33dac0` feat(knowledge): add Czech copy for incidents and retrospectives
2. Task 2: `e27b46dc` feat(knowledge): compose and parse the four retrospective sections

Task 2 test and implementation are one commit (the plan allows either).

## Verification

- `php -l` clean on all seven PHP files; the plan greps pass (`'incident_severity' =>`, `'retrospectives' =>`, `Co udělat lépe`, `function locate`, `public const array HEADINGS` count 1, `__(` count 0, `it(` count 21).
- `scripts/check-sensitive.sh` clean on the lang files and the new PHP and test files; the pre-commit hook (sensitive-content, gitleaks) passed on both commits; `pint --test` passes on all touched files.
- Unit test `tests/Unit/Knowledge/RetrospectiveSectionsTest.php`: 21 passed (113 assertions). It needs no database, so it was run once from outside the worktree with the main checkout's Pest and an auto-prepend of the two new class files; no migrations and no database were touched.
- NOT run in the worktree (post-merge of wave 1, in DDEV): `KnowledgeLangTest` (needs the enum classes of 21-01 and 21-04, which do not exist in this worktree) and `tests/Arch/KnowledgeSeamTest.php`. The class uses no `body_md` key and no renderer, so the seam test is expected to stay green.

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 2 - Missing critical functionality] Unclosed fence in the last section was not detectable by the heading count**
- **Found during:** Task 2
- **Issue:** R-21-03-5 detects a fence by counting the level-2 headings of the composed body; an unclosed fence in the last section (do_better) swallows nothing, so the composed body would still hold four headings and compose() would accept it, contradicting the behavior list ("refused with reason fence and that section's key").
- **Fix:** each section text is also parsed alone and every fenced code block must end on a closing fence line other than its opening line. The heading-count check of the plan stays as the second line of defence (reason fence, last section whose heading the parser still saw).
- **Files modified:** app/Domain/Knowledge/Support/RetrospectiveSections.php
- **Commit:** e27b46dc

### Interpretations of the plan

- Methods are `static` (the plan only gave signatures; 21-10 and 21-15 call `RetrospectiveSections::compose/parse/locate`). The parser is built once, lazily, with the MarkdownNormaliser environment.
- compose() refuses with reason `heading` also for a level-2 heading of a section that is not one of the four fixed ones (including a setext heading), because the plan demands exactly the four level-2 headings; the section reported is the one that holds the offending line.
- compose() strips leading blank lines and the trailing blank lines and spaces of each text and writes LF endings, so that `parse(compose(x))` is stable; inner lines (indentation, trailing spaces of inner lines) stay as typed.
- `locate()` numbers lines relative to the line after the heading: in a composed body the text starts two lines below its heading, the blank line after a heading maps to 0 like the heading itself, and a line before the first heading maps to `description` with its own line number.
- Exception reasons are exposed as class constants (`REASON_HEADING`, `REASON_FENCE`, `REASON_NUL`) next to the public string property required by R-21-03-5.

## Known Stubs

None.

## Threat Flags

None. T-21-08 and T-21-09 are mitigated as planned (heading and fence refusals, message without any text).

## Issues Encountered

The worktree has no `vendor` directory, so the unit test was run through the main checkout's Pest as described above. No other problems.

## Self-Check: PASSED

- FOUND: app/Domain/Knowledge/Support/RetrospectiveSections.php
- FOUND: app/Domain/Knowledge/Exceptions/InvalidRetrospectiveSection.php
- FOUND: tests/Unit/Knowledge/RetrospectiveSectionsTest.php
- FOUND: dd33dac0, e27b46dc (ancestors of HEAD)
