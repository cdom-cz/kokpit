---
phase: "22"
slug: "knowledge-search"
status: verified
# threats_open = count of OPEN threats at or above workflow.security_block_on severity (the blocking gate)
threats_open: 0
asvs_level: 1
created: "2026-12-01"
---

# Phase 22 — Security

> Per-phase security contract: threat register, accepted risks, and audit trail.

---

## Trust Boundaries

| Boundary | Description | Data Crossing |
|----------|-------------|---------------|
| browser -> KnowledgeSearchPage | typed query, page number and filters (URL and Livewire payload) are client-controlled | search text, filter ids |
| KnowledgeSearch -> knowledge_articles | only read path of the search; must stay on the scoped builder | article titles, bodies, incident rows |
| any writer -> incident row tables | Actions, fixtures, console and raw SQL change rows the hub search document is built from | incident text |
| typed word -> LIKE pattern | client text becomes a trigram pattern | search text |
| article body -> ts_headline -> HTML | stored, untrusted text becomes page markup | article text |
| non-Admin account -> search page and classes | Partner, Partner without a client, user without a role or guest asks for knowledge | knowledge content (must not cross) |
| deploy pipeline -> production database | a release decides whether the database can serve the search | text search configuration |
| repository -> public | README and CONTRIBUTING are published with the AGPL code | documentation |

---

## Threat Register

| Threat ID | Category | Component | Severity | Disposition | Mitigation | Status |
|-----------|----------|-----------|----------|-------------|------------|--------|
| T-22-01 | Elevation of privilege | KnowledgeSearchPage | high | mitigate | `#[AccessRule(Audience::AdminOnly)]` + `EnforcesPageAccessRule` (403 before mount and on every Livewire update); Partner matrix row; page tests | closed |
| T-22-02 | Tampering | typed text into `to_tsquery` | high | mitigate | SearchQuery emits only `[\p{L}\p{N}\p{M}]+` runs with `:*` joined by `&`, always a bound value; unit test over operators | closed |
| T-22-03 | Denial of service | long queries, large result sets | medium | mitigate | 200 code points, 10 words, 64 per word, 20 per page, display columns only | closed |
| T-22-04 | Information disclosure | archived knowledge in results | medium | mitigate | scoped `KnowledgeArticle::query()` base, sub-page predicate via scoped parent, token scan forbids scope removal | closed |
| T-22-05 | Tampering | hub search document out of sync | medium | mitigate | AFTER row triggers on four incident tables, two CHECKs, raw-SQL schema tests | closed |
| T-22-06 | Denial of service | tsvector over 1 MiB | high | mitigate | `left(..., 50000)` per section, body CHECK 100000, schema test | closed |
| T-22-07 | Denial of service | LIKE wildcards, unindexed scan | medium | mitigate | `AccentInsensitiveSearch::pattern()` escapes `%`, `_`, `!`; trigram from 3 characters; GIN indexes; EXPLAIN test | closed |
| T-22-08 | Denial of service | trigger lock contention | medium | mitigate | hub locked before row, trigger only on text columns and incident_id | closed |
| T-22-09 | Information disclosure | incident number enumeration | low | accept | Admin-only page; number tier is one more predicate on the scoped builder | closed |
| T-22-10 | Tampering | stored XSS through snippets | high | mitigate | sentinels, angle bracket translation, `e()` per segment, `<mark>` written only by SearchSnippet, hostile corpus DOM test, token scans | closed |
| T-22-11 | Spoofing | forged highlight via sentinel characters | medium | mitigate | control characters stripped in SQL and in SearchSnippet; unbalanced markers neutralised | closed |
| T-22-12 | Information disclosure | phase-two read of an id the viewer may not open | high | mitigate | SearchHeadlines on a clone of the scoped builder with `whereKey(ids)`; replay isolation test | closed |
| T-22-13 | Information disclosure | IDOR / existence oracle through forged filter ids | high | mitigate | SearchFilters validates type, UUID shape, existence, project-in-client; forged values dropped silently | closed |
| T-22-14 | Information disclosure | query text in error report or log | medium | mitigate | KnowledgeSearchFailed carries class and SQLSTATE only; Exceptions::fake test with canary | closed |
| T-22-15 | Denial of service | many tags, large folder subtree | low | mitigate | MAX_TAGS 20; MAX_DEPTH bounds the subtree | closed |
| T-22-16 | Information disclosure | query in URL, history and logs | low | accept | owner decision D-13; Admin-only page | closed |
| T-22-17 | Information disclosure | result, count, title or snippet leaking to non-Admin | high | mitigate | canary isolation test per account and kind, Admin ids replayed | closed |
| T-22-18 | Information disclosure | Partner reaches page with a needle or via Livewire | high | mitigate | ChannelProbe segment, 403 expected, consumed by ChannelMatrixTest | closed |
| T-22-19 | Tampering | release on a database without `kokpit_cs` / unaccent | medium | mitigate | `kokpit:deploy:verify` sixth check of presence and folding; test with mapping switched to simple | closed |
| T-22-20 | Information disclosure | connection details or instance values in output or docs | medium | mitigate | configuration name only, exceptions by class, `check-sensitive.sh` on both documents | closed |
| T-22-SC | Tampering | package installs (plans 22-01 to 22-06) | low | accept | no Phase 22 commit adds a package | closed |

*Status: open · closed · open — below high threshold (non-blocking)*
*Severity: critical > high > medium > low — only open threats at or above workflow.security_block_on count toward threats_open*
*Disposition: mitigate (implementation required) · accept (documented risk) · transfer (third-party)*

---

## Accepted Risks Log

| Risk ID | Threat Ref | Rationale | Accepted By | Date |
|---------|------------|-----------|-------------|------|
| AR-22-01 | T-22-09 | Incident number enumeration: the page is Admin-only and the number tier is one more predicate on the scoped builder | plan 22-02 | 2026-11-28 |
| AR-22-02 | T-22-16 | Query and filters in the URL for reload and sharing: owner decision D-13, Admin-only page on the Admin's own instance | owner (D-13) | 2026-11-28 |
| AR-22-03 | T-22-SC | Plans 22-01 to 22-06 install no package | plans 22-01..22-06 | 2026-11-28 |

*Accepted risks do not resurface in future audit runs.*

---

## Security Audit Trail

| Audit Date | Threats Total | Closed | Open | Run By |
|------------|---------------|--------|------|--------|
| 2026-12-01 | 26 | 26 | 0 | gsd-security-auditor |

Informational: since Phase 23, `KnowledgeArticle::constrainForPartner()` is a client-share rule for `kind = general`. KnowledgeSearch inherits whatever the model scope allows; its only caller is the Admin-only page. If the search is ever exposed to Partners, re-audit it.

---

## Sign-Off

- [x] All threats have a disposition (mitigate / accept / transfer)
- [x] Accepted risks documented in Accepted Risks Log
- [x] `threats_open: 0` confirmed
- [x] `status: verified` set in frontmatter

**Approval:** verified 2026-12-01
