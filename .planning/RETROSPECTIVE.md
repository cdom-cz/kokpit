# Retrospective

## Milestone: v1 — Kokpit

**Shipped:** 2026-10-30
**Phases:** 20 | **Plans:** 325 | **Tasks:** 691

### What Was Built

- Repository hygiene tooling first, then a platform whose conventions (UUID v7, `timestamptz`, `Money`, gap-free sequences, DB immutability, default-deny Partner scope) are enforced by failing tests.
- The full flow client -> project -> task -> time -> invoice -> payment -> income, with REST API, CNB rates, reports, Stripe payments, cash receipts and unified HTML e-mails.
- An independent Partner audit against a hand-written permission matrix.

### What Worked

- Building conventions and their enforcing tests before features (Phases 1-3) kept later phases consistent.
- Technology spikes (PDF engine, kanban board) before the dependent phases avoided rework.
- A milestone audit with gap closure (inserted Phase 17.1) caught the unbilled-time release gaps before shipping.

### What Was Inefficient

- Phase verification status went stale for most phases (`verification_status=stale`), so the close needed an override instead of a verified closeout.
- UAT and human verification of phases 10.1, 11, 12, 13 and 14 were left pending to the end.
- Phase 10 and 8 grew to 41 and 27 plans; later scope (cash, currency, e-mail) arrived as inserted or appended phases.
- A broken YAML frontmatter in one quick-task summary blocked the acknowledge step.

### Patterns Established

- Declared isolation and access rules per class (`#[AccessRule]`, `#[NotPartnerScoped]`), with architecture tests that fail on undeclared ones.
- Domain Actions as the single write path shared by UI and API.
- Test fakes assembled at runtime so no single line looks like real data.

### Key Lessons

1. Re-verify phases (or refresh their status) as they close; do not leave `human_needed` for the milestone end.
2. Quote backticks and other YAML-special values in SUMMARY frontmatter.
3. Keep gap closure as inserted decimal phases; it kept the audit trail clean.

### Cost Observations

- Model mix: not recorded
- Sessions: not recorded
- Notable: 1906 commits over 25 days

## Milestone: v1.1 — Knowledge Center

**Shipped:** 2026-12-04
**Phases:** 7 | **Plans:** 88 | **Tasks:** 97

### What Was Built

- Knowledge center with Markdown articles, folders, tags, versions, images, incidents, retrospectives, search, client sharing, AI export and an MCP server.

### What Worked

- Building the single save path and fail-closed Partner seam before content let later article kinds and MCP reuse the same rules.
- The milestone audit found secret-guard gaps, closed by a quick task before the close.

### What Was Inefficient

- Verification went stale for all seven phases again, so the close needed an override.
- Gap closure waves in Phases 18, 20 and 24 followed UAT and verification findings (dead copy button, broken image upload).
- Debug notes were left in `diagnosed` status after their fixes shipped.

### Patterns Established

- Domain Actions shared by panel and MCP; per-tool ability registries.
- Browser behaviour needs a real-browser check, not only server-side tests.

### Key Lessons

1. Close debug notes when their fix plan completes.
2. Phase 24 was added after the backlog section in ROADMAP.md; insert new phases inside the milestone block.

### Cost Observations

- Model mix: not recorded
- Sessions: not recorded

## Cross-Milestone Trends

| Milestone | Phases | Plans | Days | Closeout |
|-----------|--------|-------|------|----------|
| v1 | 20 | 325 | 25 | override_closeout |
| v1.1 | 7 | 88 | not recorded | override_closeout |
