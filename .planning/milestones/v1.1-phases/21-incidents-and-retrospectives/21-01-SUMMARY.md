---
phase: 21-incidents-and-retrospectives
plan: 01
subsystem: knowledge
tags: [knowledge, incidents, retrospectives, postgresql, constraints, sequences]
status: complete

requires:
  - phase: 20-knowledge-images
    provides: the knowledge_articles table, SaveArticle and the knowledge fixtures
provides:
  - knowledge_articles incident metadata, page type and parent kind columns with kind-guarded CHECKs
  - UNIQUE (id, kind) and the composite parent FK (parent_id, parent_kind)
  - one live retrospective per project (partial unique index) and a gap-free INC number (series incident:all)
  - SaveArticle::createOfKind() and ArticleKindColumns for general, incident, incident_page and retrospective
  - IncidentSeverity, IncidentStatus, IncidentPageType enums, IncidentDetails, IncidentTime
  - KnowledgeFixtures::incident(), incidentPage(), retrospective()
affects: [21-02, 21-03, 21-04, 21-05, 21-06, 21-07, 21-08, 21-09, 21-10, 21-11, 21-12, 21-13, 21-14, 21-15, 21-16]

tech-stack:
  added: []
  patterns:
    - "kind-conditional CHECKs plus a composite FK to UNIQUE (id, kind) to type a self-reference"
    - "ArticleKindColumns: typed per-kind columns handed to the one save path; the number is allocated after every refusable step"

key-files:
  created:
    - database/migrations/2026_11_28_000100_add_incident_and_retrospective_columns_to_knowledge_articles.php
    - app/Domain/Knowledge/Enums/IncidentSeverity.php
    - app/Domain/Knowledge/Enums/IncidentStatus.php
    - app/Domain/Knowledge/Enums/IncidentPageType.php
    - app/Domain/Knowledge/Actions/IncidentDetails.php
    - app/Domain/Knowledge/Actions/ArticleKindColumns.php
    - app/Domain/Knowledge/Support/IncidentTime.php
    - tests/Feature/Knowledge/SaveArticleKindsTest.php
    - tests/Feature/Knowledge/IncidentDetailsTest.php
  modified:
    - app/Domain/Knowledge/Actions/SaveArticle.php
    - app/Domain/Knowledge/Models/KnowledgeArticle.php
    - tests/Feature/Schema/KnowledgeTablesTest.php
    - tests/Support/KnowledgeFixtures.php
    - tests/Support/PgSchema.php
    - tests/Feature/Schema/SchemaConventionsTest.php

key-decisions:
  - "ArticleKindColumns::resolve() returns the kind's own columns without `kind`; SaveArticle::createOfKind() adds `kind` itself"
  - "KnowledgeFixtures::article() fills the incident defaults (number from the real sequence, inside one DB::transaction) so Phase 18-20 tests that create an incident through article() keep working"
  - "knowledge_articles.parent_kind is exempted from the uuid-key schema rule R1 (a composite-key discriminator, like tasks.parent_depth)"

patterns-established:
  - "createOfKind(): authorise, classification rule of the kind, targets, normalise, guard, image lock, kind->resolve() (number), insert"
  - "Per-kind classification rule: general any, incident no folder, sub-page and retrospective none"

requirements-completed: [INC-01, INC-03, INC-04, RETRO-01]

duration: 1h 10m
completed: 2026-11-28
commits: 3
plan_head_before: 4ee6cfd8145f4d2e99778f6c10203e7b832d7aaf
plan_head_after: 9a89de89db4dbcbc0e56e83fcaefd08fb1097579
actuals:
  tokens: 32000
  tasks: 3
  commits: 3
---

# Phase 21 Plan 01: Incident and retrospective schema and save seam Summary

**Incident hubs, incident sub-pages and per-project retrospectives share the one knowledge table and the one SaveArticle path, with every shape rule (metadata per kind, parent is an incident, one live retrospective, no client sharing) enforced by CHECKs, a composite FK and partial unique indexes, and INC-NNNN numbers allocated gap-free inside the creating transaction.**

## Performance

- **Tasks:** 3 of 3 (1 tracer, 2 auto)
- **Files:** 9 created, 6 modified (15 touched)
- **Verification state:** only `php -l`, the plan greps and `scripts/check-sensitive.sh` ran here. Per the project rules (worktree), the migration and every DB-backed Pest run happen after the wave merge on the HEAD branch. No test has been executed yet.

## Accomplishments

- One migration adds eight nullable columns and the named constraints and indexes of R-21-01-2: both incident CHECKs (all six columns on an incident, none elsewhere), number, severity, status, zone-shape and affected-system checks, the page type pair of CHECKs, `parent_kind` check, the composite FK `(parent_id, parent_kind)` to `UNIQUE (id, kind)`, the sub-page no-links check, the retrospective-needs-project check, `client_visible` only on general, the incident number unique index and the one-live-retrospective partial unique index. `down()` refuses while any non-general row exists.
- `SaveArticle::createOfKind()` serves all four kinds; `create()` is a one-line delegate. The incident number is allocated by `ArticleKindColumns::resolve()` after the secret guard and the image lock and before the insert, so a refused save consumes no number.
- `ArticleKindColumns::assertClassificationFor()` is applied in create and update: general any, incident refuses a folder (field error on `folder_id`), sub-page and retrospective refuse any classification (programming error).
- `IncidentDetails` validates and normalises the metadata (UTC instant from text or Carbon, IANA zone allow-list through `IncidentTime::isKnownZone`, enums, trimmed affected system, NUL refusal, field-keyed errors). `IncidentTime::format()` shows the instant in the incident's zone with the zone named.
- Model: eight @property lines, six logged attributes (never `affected_system`), casts, `incidentReference()` (`INC-0001`) and `pages()`.
- Fixtures: `incident()`, `incidentPage()`, `retrospective()`, and incident defaults inside `article()`.
- Tests written (unrun): schema cases for every constraint in `KnowledgeTablesTest`, seam cases in `SaveArticleKindsTest`, validation, DST and far-zone cases in `IncidentDetailsTest`.

## Task Commits

1. **Task 1 (tracer): incident hub through SaveArticle with INC-0001 and DB-level metadata rules** - `db77d6dd` (feat)
2. **Task 2: sub-pages and retrospectives through the same seam** - `a7cb8073` (feat)
3. **Task 3: incident time in its own zone, metadata validation and fixtures** - `9a89de89` (feat)

## Deviations from Plan

### Auto-fixed Issues

**1. [Rule 3 - Blocking] Schema rule R1 would reject `knowledge_articles.parent_kind`**
- **Found during:** Task 1
- **Issue:** `SchemaConventionsTest` R1 requires every foreign-key column to be uuid. `parent_kind` is a text member of the composite FK `(parent_id, parent_kind)` the plan prescribes, so R1 (and the pinned exempt list) would fail after the merge. The plan did not list `PgSchema.php` or `SchemaConventionsTest.php`.
- **Fix:** Added `knowledge_articles.parent_kind` with a reason to `PgSchema::EXEMPT` (precedent: `tasks.parent_depth`) and to the pinned key list in `SchemaConventionsTest`.
- **Files modified:** tests/Support/PgSchema.php, tests/Feature/Schema/SchemaConventionsTest.php
- **Commit:** db77d6dd

**2. [Rule 3 - Blocking] `KnowledgeFixtures::article()` incident defaults moved into Task 1**
- **Found during:** Task 1
- **Issue:** The plan lists the fixture change under Task 3, but Task 1's own behavior list requires Phase 18-20 tests that create an incident through `article()` to keep passing once the migration lands. Without the defaults those tests would hit the new incident CHECK within Task 1.
- **Fix:** `article()` now runs in one `DB::transaction` and fills the six incident columns (number from `SequenceAllocator`, `'Europe/Prague'` as a literal in Task 1, `IncidentTime::DEFAULT_ZONE` from Task 3 on). The public `incident()`, `incidentPage()` and `retrospective()` fixtures stay in Task 3 as planned.
- **Files modified:** tests/Support/KnowledgeFixtures.php
- **Commits:** db77d6dd, 9a89de89

**3. [Rule 1 - Correctness of own tests] SQLSTATE of a RESTRICT delete**
- **Found during:** Task 2
- **Issue:** A delete of a hub that still has a sub-page is refused by the RESTRICT FK with `23001` (restrict_violation, as the existing Phase 18 case at the article-with-version delete), not `23503`.
- **Fix:** The new test expects `23001`.
- **Commit:** a7cb8073

**Total deviations:** 3 (2 blocking, 1 test-expectation correction). **Impact:** none on scope; two extra test-support files touched.

## Plan notes and risks to check after the merge

- `IncidentTime::format()` reads `knowledge.incidents.meta.occurred` and `IncidentDetails` / `ArticleKindColumns` read `knowledge.incidents.errors.*` and `knowledge.errors.nul_character`; plan 21-03 writes those strings and the `enums.incident_*` labels. The `IncidentDetailsTest` format assertions (`14:05`, zone name) and the enum label calls pass only with 21-03 merged. The seam and schema tests assert keys, values and SQL states only.
- Expected on the first post-merge run, in this order: `ddev exec php artisan migrate`, then `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Schema tests/Feature/Knowledge/SaveArticleKindsTest.php tests/Feature/Knowledge/IncidentDetailsTest.php tests/Feature/Knowledge/SaveArticleTest.php tests/Arch/KnowledgeSeamTest.php tests/Arch/ActivityAllowlistTest.php`. Not run in the worktree (no vendor, no database).
- The overlap case of the DST test asserts only what PHP itself returns (`utc()` of the parsed value); the gap case additionally pins `01:30` UTC / `03:30` Prague, the documented resolution.
- `knowledge_articles_client_visible_general_check` is stricter than the Phase 18 kind check, which stays; existing Phase 18 tests that expected a client-visible incident to be allowed were turned into refusals (KnowledgeTablesTest).

## Known Stubs

None.

## Threat Flags

None. The plan's threat register (T-21-01 to T-21-04, T-21-59) is covered by the migration constraints, the allowlist (no `affected_system`, title or body) and the typed `ArticleKindColumns`.

## Self-Check: PASSED

- Files: migration, three enums, IncidentDetails, ArticleKindColumns, IncidentTime, SaveArticleKindsTest, IncidentDetailsTest all exist; `php -l` clean on every touched PHP file.
- Commits `db77d6dd`, `a7cb8073`, `9a89de89` are ancestors of HEAD.
- Plan greps: `function createOfKind`, `incident:all`, `knowledge_articles_id_kind_unique`, `knowledge_articles_incident_null_check`, `throw new RuntimeException`, `knowledge_articles_client_visible_general_check`, `knowledge_articles_parent_kind_fk`, `knowledge_articles_one_live_retrospective`, `function sortOrder`, `function pages`, `function assertClassificationFor`, `function incidentReference`, the three fixtures, `DateTimeZone::listIdentifiers`, `Pacific/Auckland` all present.
- Not verified here (needs the merged tree and DDEV): the migration, every Pest run, PHPStan.
