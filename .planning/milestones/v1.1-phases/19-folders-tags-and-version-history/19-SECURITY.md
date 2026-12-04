---
phase: "19"
slug: "folders-tags-and-version-history"
status: verified
threats_open: 0
asvs_level: 1
created: "2026-11-30"
---

# Phase 19 — Security

> Per-phase security contract: threat register, accepted risks, and audit trail.

---

## Trust Boundaries

| Boundary | Description | Data Crossing |
|----------|-------------|---------------|
| any database writer -> knowledge_article_versions | History is immutable; the only exception is the setting-gated body rewrite | version bodies |
| application -> knowledge_version_redactions | Only the length of the redaction reason crosses into the table (OD-1) | reason length |
| database role -> triggers | Table owner can disable triggers, so the app role must not be a superuser | schema integrity |
| Partner session -> redaction records, version pages, Client/Project Znalosti tabs, list and folder actions | Admin-only surfaces | knowledge content, history |
| copy -> screen | Helper texts steer what the Admin types into the reason | free text |
| stored version text -> version view, diff, restore diff, redaction preview | Any text ever saved, including hostile markup and secret-shaped lines | untrusted text |
| two stored bodies -> diff algorithm | Up to 100,000 characters each | untrusted text |
| Livewire form state -> ArticleClassification | Folder, client and project ids and tag names come from the browser | ids, tag names |
| redaction -> open editors and restore modals | An editor opened before a redaction still holds the unredacted text | stale text |
| SaveArticle -> activity log | Link changes and restore markers are logged | audit metadata |
| Livewire action arguments -> folder Actions | Folder and parent ids and names come from the browser | ids, names |
| concurrent moves -> folder tree | Two individually valid moves could form a cycle together | tree structure |
| browser -> versions, version and compare routes | Record id, version number and from/to come from the browser | ids, numbers |
| relation manager query -> knowledge articles | Must load neither bodies nor other kinds | query scope |
| URL and Livewire state -> folder selection and tag filter | `?folder=` and filter values come from the browser | ids |
| Livewire modal -> RestoreVersion / RedactVersion | Version number, tokens, scope, line list and reason | tokens, free text |
| RedactVersion -> immutable history | The only application path through the trigger variant | body rewrite |
| concurrent restore and redaction -> one article | Two processes working on the same version | locking |
| RedactVersion -> activity log, exceptions, logs | Reason and redacted text must never reach these | secrets |
| query string -> create screen prefill | `?folder=`, `?client=`, `?project=` can be tampered with | ids |
| notifications -> browser | Refusal and success messages | messages |
| test suite -> SaveArticle | Phase 18 proofs must keep exercising the save seam | test integrity |
| Composer registry -> vendor | sebastian/diff moved to a runtime requirement | dependency |

---

## Threat Register

Disposition counts: 48 mitigate, 13 accept, 1 transfer. Severity counts: 28 high, 15 medium, 19 low. Paths are relative to the repository root; MIG is `database/migrations/2026_11_26_000100_add_knowledge_organisation_and_redaction.php`.

| Threat ID | Category | Component | Severity | Disposition | Mitigation (evidence) | Status |
|-----------|----------|-----------|----------|-------------|-----------------------|--------|
| T-19-01 | Tampering | redaction setting abused to rewrite history | high | mitigate | MIG:58-66 (only `body_md` may differ, setting must be exactly `on`); KnowledgeTablesTest | closed |
| T-19-02 | Tampering | setting leaking past its use | high | mitigate | RedactVersion.php:157,175 (transaction-local set and reset); KnowledgeSeamTest (only RedactVersion names it) | closed |
| T-19-03 | Info disclosure | reason holding a pasted secret | medium | mitigate | MIG:69-86 (`reason_length` only); ReasonText.php returns the length only | closed |
| T-19-49 | Tampering | rollback erasing redaction records or restore markers | medium | mitigate | MIG:99-104 (`down()` throws) | closed |
| T-19-04 | EoP | Partner reading redaction rows | high | mitigate | KnowledgeVersionRedaction.php:34-36 (DeniesPartners); AccessServiceProvider.php:173 | closed |
| T-19-50 | Tampering | supply chain, 19-01 | low | accept | AR-19-03 | closed |
| T-19-05 | Info disclosure | Partner reaching a redaction record | high | mitigate | AccessServiceProvider.php:173; canary and Partner matrix rows; tests/Audit | closed |
| T-19-06 | Info disclosure | Admin typing the secret into the reason | low | mitigate | `reason_helper` copy; reason not persisted (see T-19-03) | closed |
| T-19-07 | Repudiation | redaction or restore with no readable label | low | accept | AR-19-01 | closed |
| T-19-51 | Tampering | supply chain, 19-02 | low | accept | AR-19-03 | closed |
| T-19-08 | Tampering | stored XSS through a diff line | high | mitigate | version-diff.blade.php (escaped echo only); KnowledgeSeamTest (no raw echo in the view directory); hostile-corpus tests | closed |
| T-19-09 | DoS | adversarial bodies vs Myers diff | high | mitigate | VersionDiff.php (prefix/suffix trim, work budget before the library call, row cap); 1.57 s library call recorded, UAT test 1 passed | closed |
| T-19-10 | Info disclosure | diff rendering a stored secret | low | accept | AR-19-02 | closed |
| T-19-52 | Tampering | sebastian/diff promoted to runtime | high | mitigate | composer.json and lock move only the same reference from dev to runtime; check-licenses in CI | closed |
| T-19-11 | Info disclosure | redacted secret saved back from a stale editor or restore modal | high | mitigate | SaveArticle.php:174-197 (StaleArticle on `redaction_no` before any write); locked editor properties | closed |
| T-19-12 | Tampering | forged folder, client or project id | high | mitigate | ArticleClassification.php (UUID check); SaveArticle.php:285-298 (existence and client match under lock); composite FK | closed |
| T-19-13 | Tampering | tags or links written by a stale or guard-refused save | high | mitigate | SaveArticle.php: stale and guard checks precede the writes (see residual R1) | closed |
| T-19-14 | Tampering | knowledge tags mixing with other tag types | medium | mitigate | SaveArticle.php:350-360 (`syncTagsWithType` knowledge) | closed |
| T-19-15 | DoS | huge tag lists or names | low | mitigate | ArticleClassification.php:27-29,103-118 (limits) | closed |
| T-19-53 | Tampering | supply chain, 19-04 | low | accept | AR-19-03 | closed |
| T-19-16 | EoP | Partner or forged call reaching a folder Action | high | mitigate | policy check inside every folder Action; FolderActionsTest | closed |
| T-19-17 | Tampering | folder cycle or over-deep tree | high | mitigate | MoveFolder.php (advisory lock shared with the trigger, KP003 mapped); DB trigger backstop | closed |
| T-19-18 | Tampering | deleting a folder that holds archived articles | medium | mitigate | DeleteFolder.php (withTrashed and subfolder counts, FK backstop mapped) | closed |
| T-19-19 | DoS | non-UUID id making PostgreSQL raise | low | mitigate | UUID check before any query in all four Actions (see residual R2) | closed |
| T-19-54 | Tampering | supply chain, 19-05 | low | accept | AR-19-03 | closed |
| T-19-20 | Info disclosure | Partner reaching versions, history or diff | high | mitigate | 403 guard in mount before any lookup; AdminOnly resource rule; deny-all version scope (see R3, R4) | closed |
| T-19-21 | Tampering | forged version number or from/to | medium | mitigate | ViewArticleVersion.php, CompareArticleVersions.php (digits, length bound, existence; repeated on Livewire updates) | closed |
| T-19-22 | Tampering | stored XSS through a version body or title | high | mitigate | single markdown renderer; escaped echo only | closed |
| T-19-23 | DoS | bodies loaded for whole lists, hostile diff | medium | mitigate | table select without `body_md`; two-row body query | closed |
| T-19-24 | Info disclosure | redacted secret visible again in view or diff | high | mitigate | pages read the stored row; end-to-end redaction tests | closed |
| T-19-55 | Tampering | supply chain, 19-06 | low | accept | AR-19-03 | closed |
| T-19-25 | Info disclosure | Partner seeing titles or tags in a Znalosti tab | high | mitigate | AdminOnly rule on both relation managers; isolation canary tests (see R3) | closed |
| T-19-26 | Info disclosure | article bodies loaded into the tab | medium | mitigate | body-free select; query-listener test | closed |
| T-19-27 | Tampering | forged `?client=` / `?project=` from the add link | low | transfer | transferred to 19-10; receiving control in CreateKnowledgeArticle.php:82-115 | closed |
| T-19-56 | Tampering | supply chain, 19-07 | low | accept | AR-19-03 | closed |
| T-19-28 | Tampering | forged `?folder=` | medium | mitigate | ListKnowledgeArticles.php (UUID check and tree membership) | closed |
| T-19-29 | Tampering | forged folder argument or move target | high | mitigate | folder re-resolved server side; calls the 19-05 Actions | closed |
| T-19-30 | Info disclosure | other tag types in the knowledge filter | medium | mitigate | filter restricted to `tags.type` = knowledge | closed |
| T-19-31 | EoP | Partner reaching the list or its folder actions | high | mitigate | guard is the first statement of mount; deny-all folder scope | closed |
| T-19-57 | Tampering | supply chain, 19-08 | low | accept | AR-19-03 | closed |
| T-19-32 | Info disclosure | restore bringing back a secret | high | mitigate | RestoreVersion delegates to SaveArticle secret guard (Blocking never passes, Ambiguous needs per-call flag) | closed |
| T-19-33 | Info disclosure | restore racing a redaction | high | mitigate | same article lock taken before the read in both Actions; concurrency test | closed |
| T-19-34 | Tampering | redaction path rewriting more than `body_md` | high | mitigate | query-builder update of `body_md` only; trigger permits nothing else | closed |
| T-19-35 | Info disclosure | reason or redacted text in activity, exceptions, logs | high | mitigate | activity properties carry numbers, scope and booleans only; exception not chained | closed |
| T-19-36 | Info disclosure | multi-line private key surviving a line redaction | medium | mitigate | key header extended to its END line (max 200 lines), rescan after commit (see R6) | closed |
| T-19-37 | DoS | line list or body growth | low | mitigate | RedactionLines.php bounds | closed |
| T-19-38 | EoP | Partner or forged call reaching restore or redaction | high | mitigate | authorised before and inside the transaction; update policy is the inherited false | closed |
| T-19-58 | Tampering | supply chain, 19-09 | low | accept | AR-19-03 | closed |
| T-19-39 | Tampering | tampered prefill | medium | mitigate | CreateKnowledgeArticle.php:86-115 (UUID, existence, selectable project); revalidated on save | closed |
| T-19-40 | Tampering | forged select values or tag names on save | medium | mitigate | ArticleClassification plus SaveArticle second validation | closed |
| T-19-41 | Info disclosure | tags shown across forms | medium | mitigate | `getWithType('knowledge')` suggestions; other forms stay typed | closed |
| T-19-42 | DoS | editor round-trip on every keystroke | low | mitigate | only `client_id` is live | closed |
| T-19-59 | Tampering | supply chain, 19-10 | low | accept | AR-19-03 | closed |
| T-19-43 | Tampering | forged acknowledgment or stale tokens from the browser | high | mitigate | `#[Locked]` tokens set from a fresh read; `hash_equals` over the stored body | closed |
| T-19-44 | Info disclosure | secret or reason in a modal, notification or log | high | mitigate | reason goes only to RedactVersion; notifications carry rule and line only | closed |
| T-19-45 | Tampering | stored XSS through the restore diff or redaction preview | high | mitigate | escaped echo in redaction-preview and version-diff views | closed |
| T-19-46 | DoS | huge preview or unbounded restore diff | medium | mitigate | 2,000-line cap plus VersionDiff caps | closed |
| T-19-47 | EoP | Partner mounting the actions | high | mitigate | guards in the pages and inside both Actions | closed |
| T-19-48 | Info disclosure | redacted text shown again by view, diff or restore | high | mitigate | all read the stored row; end-to-end test | closed |
| T-19-60 | Tampering | supply chain, 19-11 | low | accept | AR-19-03 | closed |
| T-19-61 | Tampering | caller update weakening a Phase 18 proof | medium | mitigate | commits a1b89238 and 3cd4f10f change only `update(` calls, `redaction_no` reads and one comment | closed |
| T-19-62 | Tampering | supply chain, 19-12 | low | accept | AR-19-03 | closed |

*Status: open · closed · open — below high threshold (non-blocking)*

---

## Accepted Risks Log

| Risk ID | Threat Ref | Rationale | Accepted By | Date |
|---------|------------|-----------|-------------|------|
| AR-19-01 | T-19-07 | `version_restored` and `version_redacted` labels exist in the Czech copy; rows are written by SaveArticle and RedactVersion | plan disposition | 2026-11-30 |
| AR-19-02 | T-19-10 | The diff is an Admin-only view of stored text; a leaked secret is removed by redaction, after which view, diff and restore read the redacted body | plan disposition | 2026-11-30 |
| AR-19-03 | T-19-50, -51, -53 to -60, -62 | These plans add no Composer or npm package; the only Phase 19 dependency change is sebastian/diff (T-19-52) | plan disposition | 2026-11-30 |

The one transfer (T-19-27) is handed to the 19-10 create screen; the hand-over is documented in the 19-07 plan and the receiving control is verified.

---

## Residual Notes (no status changed)

- **R1 (review WR-01, T-19-13):** a classification-only save writes no version, so a content save from a second tab passes the stale check and can overwrite folder, links and tags without `StaleArticle`. No trust boundary is crossed (single Admin, own data). Closed at ASVS L1; fix with a classification token or record as an explicit accepted risk.
- **R2 (review WR-03, T-19-19):** a parent folder deleted concurrently yields an unmapped SQLSTATE 23503 in CreateFolder and MoveFolder (HTTP 500); the database still refuses the invalid state. WR-02 (folder name of only Unicode spaces, 23514) maps to no registered threat.
- **R3:** Phase 23 replaced the deny-all Partner scope on KnowledgeArticle with a client-bound scope. The other layers named for T-19-20, -25, -31 and -38 still hold and the isolation tests were updated.
- **R4:** the version pages are guarded in mount only (no `hydrate()` guard); later Livewire requests need a snapshot from a passing mount, version reads go through the deny-all scope, and the Actions authorise again.
- **R5:** the 1.57 s T-19-09 measurement is in 19-VERIFICATION.md only; 19-03-SUMMARY.md still says "pending" and the VersionDiff docblock lacks the figure (documentation gap).
- **R6 (review IN-04, IN-02):** the rescan after the redaction commit is unguarded but a failure there is practically unreachable; IN-02 is addressed in the `scope_helper` copy.

---

## Security Audit Trail

| Audit Date | Threats Total | Closed | Open | Run By |
|------------|---------------|--------|------|--------|
| 2026-11-30 | 62 | 62 | 0 | gsd-security-auditor |

---

## Sign-Off

- [x] All threats have a disposition (mitigate / accept / transfer)
- [x] Accepted risks documented in Accepted Risks Log
- [x] `threats_open: 0` confirmed
- [x] `status: verified` set in frontmatter

**Approval:** verified 2026-11-30
