---
phase: 22-knowledge-search
plan: 06
subsystem: infra
tags: [postgres, full-text-search, deploy-verify, documentation]

requires:
  - phase: 22-knowledge-search
    provides: "plan 22-01 migration creating public.kokpit_cs (guarded) and the generated search_vector"
provides:
  - "SearchConfiguration support class (presence and folding check of public.kokpit_cs)"
  - "sixth readiness check of kokpit:deploy:verify (Fulltextove hledani)"
  - "README requirement and CONTRIBUTING Search convention, checklist item and readiness rule for the knowledge search"
affects: [deploy, operations, knowledge-search]

actuals:
  tokens: 6500
  tasks: 2
  commits: 2
plan_head_before: 25f6b08d7b6d8f94b5c1bd17cf7437f41a229399
plan_head_after: ef4d7131345dc11dd1d760e8a4550501dd40c5e6
commits: 2

tech-stack:
  added: []
  patterns: ["readiness check asks the catalogue with a bound name, fails with a fixed translated reason naming only the configuration"]

key-files:
  created:
    - app/Domain/Knowledge/Support/SearchConfiguration.php
  modified:
    - app/Console/Commands/DeployVerifyCommand.php
    - lang/cs/kokpit.php
    - tests/Feature/Operations/DeployVerifyCommandTest.php
    - README.md
    - CONTRIBUTING.md

key-decisions:
  - "foldsCzech() casts the bound sample with ?::text so to_tsvector overload resolution is unambiguous with an untyped parameter"
  - "The README names the guarded block of the migration instead of repeating the nine token types, so the migration stays the single source of the mapping"

requirements-completed: [SRCH-02]

status: complete
duration: 20min
completed: 2026-11-29
---

# Phase 22 Plan 06: Knowledge search readiness gate and documentation Summary

`kokpit:deploy:verify` now has a sixth check that stops a deploy whose database lacks `public.kokpit_cs` or maps words without `unaccent`, and README and CONTRIBUTING tell operators and contributors what the knowledge search needs.

## Accomplishments

- `SearchConfiguration` (`NAME`, `QUALIFIED`, `SAMPLE`, `FOLDED`, `isAvailable()`, `foldsCzech()`): presence is asked from `pg_ts_config` joined to `pg_namespace` with the name bound; folding compares `to_tsvector('public.kokpit_cs'::regconfig, 'Žluťoučký KŮŇ')` with `'kun':2 'zlutoucky':1`.
- Sixth check `search` in `DeployVerifyCommand` with the copy "Fulltextové hledání"; the failure reason names only `public.kokpit_cs`, exceptions are reported by class as before. The success line now says all six checks passed.
- Tests: the success and GD-failure cases use the new counts (six and five "v pořádku"), a new case covers presence (default, `kokpit_cs`, unknown, injection-shaped name), and a new case switches the mapping of `asciiword, word` to `simple` inside the test transaction and expects exit 1 with the qualified name and "Databáze: v pořádku".
- README: requirements bullet for the configuration and the owner steps when the migrating role lacks CREATE on schema public. CONTRIBUTING: Search paragraph extended with the knowledge search (generated weighted vector, triggers, trigram leg, snippets, mapping-change rule, guarding tests), a deployment checklist item and the readiness rule.

## Task Commits

1. Task 1 (tracer): `e411e573` feat(deploy): gate readiness on the knowledge search configuration
2. Task 2: `ef4d7131` docs(search): document the knowledge search and its database needs

## Deviations from Plan

None - plan executed exactly as written. The worktree rule forbids migrations and test runs, so the Pest suite was not run here; see below.

## Verification

- `php -l` clean on all four PHP files; Pint `--test` passed (via the main checkout binary); `scripts/check-sensitive.sh` clean on all touched files, and the hook (sensitive-content, gitleaks) passed on both commits.
- Greps of the acceptance criteria hold (`function foldsCzech`, `pg_ts_config`, `check('search'`, `search_config_missing`, `všech šest kontrol prošlo`, `kokpit_cs` in README and CONTRIBUTING, `incident_follow_ups_search_text_sync`, `KnowledgeSearchVisibilityTest`).
- Pending after the wave 2 merge into the HEAD branch: `ddev exec php -d memory_limit=1G vendor/bin/pest tests/Feature/Operations/DeployVerifyCommandTest.php tests/Feature/Localisation/LangEncodingTest.php` (never `--parallel`). The folding test depends on the migration of 22-01 having run there.

## Known Stubs

None.

## Threat Flags

None. The check reads the catalogue with a bound name and prints a fixed constant; no new endpoint or trust boundary.

## Self-Check: PASSED

- FOUND: app/Domain/Knowledge/Support/SearchConfiguration.php
- FOUND: commits e411e573 and ef4d7131 in the branch history
