---
phase: "20"
slug: "image-attachments"
status: verified
threats_open: 0
asvs_level: 1
created: "2026-11-30"
---

# Phase 20 — Security

> Per-phase security contract: threat register, accepted risks, and audit trail.

---

## Trust Boundaries

| Boundary | Description | Data Crossing |
|----------|-------------|---------------|
| Browser upload to server | Admin uploads an image through the editor (Livewire temporary upload, then re-encode) | Untrusted file bytes, file name, EXIF metadata |
| Markdown renderer to browser | Article text with image references is rendered to HTML | Alt text, internal image route paths |
| Image route to browser | Authorised route streams bytes from the private bucket | Image bytes, access decision per article |
| Application to private bucket | Objects stored and deleted by actions and the prune job | Re-encoded images, object keys |
| Database | Image rows, version and article reference tables, guard trigger | Article-to-image bindings, stored type, size and digest |

---

## Threat Register

Audit result: 43 threats (T-20-01 to T-20-42 plus T-20-SC), 43 closed, 0 open. Evidence paths are relative to the repository root.

| Threat ID | Category | Component | Severity | Disposition | Mitigation | Status |
|-----------|----------|-----------|----------|-------------|------------|--------|
| T-20-01 | Information disclosure | cross-article reference | high | mitigate | Composite FKs `(version_id, article_id)` and `(image_id, article_id)` in the images migration; `KnowledgeTablesTest` | closed |
| T-20-02 | Tampering | stored type/size/digest rewrite | high | mitigate | Guard trigger `kokpit_refuse_knowledge_image_change` (KP001) and mime CHECK; `KnowledgeTablesTest` | closed |
| T-20-03 | Tampering | cleanup deletes a referenced image | high | mitigate | `ON DELETE RESTRICT` keys; writers pinned by `KnowledgeSeamTest` | closed |
| T-20-04 | Elevation of privilege | Partner reads image or reference rows | high | mitigate | DeniesPartners and AdminOnly on the reference model; image model since Phase 23 uses IsolatesPartners with its own policy (superseded by Phase 23 D-11) | closed |
| T-20-05 | Tampering / Elevation of privilege | SVG or HTML polyglot | high | mitigate | Magic-byte format detection, header agreement, forced decode, GD re-encode from a fresh canvas (`ImagePipeline`); `ImagePipelineTest` | closed |
| T-20-06 | Denial of service | decompression bomb | high | mitigate | 10 MiB cap, 24 MP cap and memory preflight before decode; `ImagePipelineTest` | closed |
| T-20-07 | Information disclosure | EXIF / metadata | high | mitigate | Re-encode onto a fresh canvas; `ImageMetadataStripTest`, `ImageUploadTest` | closed |
| T-20-08 | Tampering | animated container | medium | mitigate | GIF, APNG and animated WebP refused before decode (`Animation`); `ImagePipelineTest` | closed |
| T-20-09 | Denial of service | deploy target without GD | medium | mitigate | `DeployVerifyCommand` GD check in initCommands, `php85-gd` in `zerops.yml`, `ext-gd` in `composer.json`; UAT test 2 passed | closed |
| T-20-10 | Tampering | supply chain (GD dependency) | low | accept | No registry download; lock adds only the `ext-gd` platform requirement (plan 20-03) | closed |
| T-20-11 | Information disclosure | tracking pixel / external image | high | mitigate | Non-internal image becomes alt text (`LinkAndImagePolicy`), `InternalImageSrcSanitizer`; `KnowledgeMarkdownTest` | closed |
| T-20-12 | Information disclosure | other article's image via crafted reference | high | mitigate | `ArticleImages` limited to the article id, own pending images only in preview; `KnowledgeImageScreensTest` | closed |
| T-20-13 | Tampering | stored XSS through alt text, raw HTML or fallback | high | mitigate | `html_input` escape, `MissingImageRenderer` escaping; `KnowledgeMarkdownTest` | closed |
| T-20-14 | Information disclosure | context leaks between renders | medium | mitigate | Context reset in `finally`; `KnowledgeMarkdownTest` | closed |
| T-20-15 | Elevation of privilege | storeImageUpload by a Partner or forged request | high | mitigate | Page mount 403, AdminOnly resource, `create` authorisation in `StoreArticleImage`; `ImageUploadTest`, `StoreArticleImageTest` | closed |
| T-20-16 | Information disclosure | original upload with EXIF left in livewire-tmp | medium | mitigate | Temporary file deleted in `finally`; residual documented (see Accepted Risks) | closed |
| T-20-17 | Tampering | Markdown injection through file name | medium | mitigate | `ImageNames::altText()` makes the alt text inert; `ImageNamesTest` | closed |
| T-20-18 | Tampering | row without object, or object without row | medium | mitigate | Object stored first, removed on row failure (`StoreArticleImage`); `StoreArticleImageTest` | closed |
| T-20-19 | Information disclosure | binding another article's image | high | mitigate | `BindArticleImages` checks plus DB backstop; `SaveArticleImagesTest` | closed |
| T-20-20 | Tampering | reference index drifts from text | high | mitigate | Index synced inside the save transaction, resynced on redact; `KnowledgeSeamTest`, `RedactVersionImagesTest` | closed |
| T-20-21 | Denial of service | deadlock between saves | low | mitigate | Fixed lock order: article row first, image rows by id | closed |
| T-20-22 | Information disclosure | IDOR on the image route | high | mitigate | Authenticated route, viewAny, scoped lookup (404), pending image only for its uploader, article view Gate; Partner step superseded by Phase 23 D-11 (scoped 404); `KnowledgeAttachmentRouteTest`, `RouteWalkTest` | closed |
| T-20-23 | Information disclosure | bucket or presigned URL reaches browser | high | mitigate | Bytes streamed by `$disk->response`, no URL or redirect; `KnowledgeAttachmentRouteTest` | closed |
| T-20-24 | Elevation of privilege | image served as active content | medium | mitigate | Stored mime, `nosniff`, `default-src 'none'; sandbox`; `KnowledgeAttachmentRouteTest` | closed |
| T-20-25 | Information disclosure | stale link after logout | high | mitigate | No signed URLs, session-bound route; residual browser cache accepted (see Accepted Risks) | closed |
| T-20-26 | Information disclosure | 304 reveals existence | medium | mitigate | 304 only after all authorisation checks; `KnowledgeAttachmentRouteTest` | closed |
| T-20-27 | Denial of service | request flood | low | mitigate | Per-user rate limit `knowledge.image_rate_limit_per_minute`; `KnowledgeAttachmentRouteTest` | closed |
| T-20-28 | Information disclosure | preview context exposes foreign or pending images | high | mitigate | Owner id passed only by the preview; `KnowledgeImageScreensTest` | closed |
| T-20-29 | Information disclosure | bucket or temporary URL in a page | high | mitigate | `path()` only, `fileAttachments(false)`; `KnowledgeImageScreensTest`, `ImageEditorWiringTest` | closed |
| T-20-30 | Tampering | DOM XSS in the editor script | medium | mitigate | createElement and textContent only, reply used as text; sink test in `CreateKnowledgeArticleTest` | closed |
| T-20-31 | Tampering | deleting a referenced image | high | mitigate | `PruneImages` stamps only unreferenced images, 7 days, lock and recheck, RESTRICT keys; `PruneKnowledgeImagesTest` | closed |
| T-20-32 | Tampering | race between cleanup and save | high | mitigate | Row locks in `PruneImages` and `BindArticleImages`; `KnowledgeImageCleanupConcurrencyTest` | closed |
| T-20-33 | Information disclosure | redacted screenshot kept indefinitely | medium | mitigate | Resync on redact, daily prune on one server, immediate path via `DeleteImageForGood` | closed |
| T-20-34 | Information disclosure | reason or file name in logs | high | mitigate | Reason validated then dropped, `reason_recorded` flag only; `DeleteImageForGoodTest`, `KnowledgeSeamTest` | closed |
| T-20-35 | Elevation of privilege | Partner deletes an image | high | mitigate | `update` gate on image and article, no Partner grant; `DeleteImageForGoodTest` | closed |
| T-20-36 | Repudiation | delete leaves no trace | medium | mitigate | `image_deleted` activity row with causer in the same transaction; `DeleteImageForGoodTest` | closed |
| T-20-37 | Information disclosure | ImageColumn resolves a disk URL | high | mitigate | Absolute `route()` URL in the relation manager; `KnowledgeArticleImagesRelationManagerTest` | closed |
| T-20-38 | Elevation of privilege | Partner reaches the relation manager or its action | high | mitigate | AdminOnly and access-rule enforcement; view screen answers 404 per D-18; `PartnerMatrix` | closed |
| T-20-39 | Information disclosure | reason or file name in notification or history | medium | mitigate | Fixed translation keys only; `KnowledgeArticleImagesRelationManagerTest` | closed |
| T-20-40 | Tampering | report() as an injection path | low | mitigate | Single `console.error`, literal callers; `ImageEditorWiringTest` | closed |
| T-20-41 | Information disclosure | console leaks file name, content or URL | low | mitigate | Only error objects or non-ok replies are passed; no file name | closed |
| T-20-42 | Denial of service | Livewire object shape / hung queue | low | mitigate | Capability check in `wireOf()`, named stage, store call inside a Promise executor; `ImageEditorWiringTest`, UAT test 1 passed | closed |
| T-20-SC | Tampering | npm/pip/cargo installs | high | mitigate | Plan 20-12 range touches no package or lock file | closed |

*Status: open · closed · open — below high threshold (non-blocking)*
*Severity: critical > high > medium > low — only open threats at or above workflow.security_block_on count toward threats_open*
*Disposition: mitigate (implementation required) · accept (documented risk) · transfer (third-party)*

---

## Accepted Risks Log

| Risk ID | Threat Ref | Rationale | Accepted By | Date |
|---------|------------|-----------|-------------|------|
| AR-20-01 | T-20-10 | Supply chain: no registry download, lock adds only the `ext-gd` platform requirement (plan 20-03) | plan 20-03 decision | 2026-11-30 |
| AR-20-02 | T-20-16 | A crash before `finally` leaves the original upload in `livewire-tmp/` until the one-day expiry (research Pitfall 8, documented in README and CONTRIBUTING) | phase research decision | 2026-11-30 |
| AR-20-03 | T-20-25 | `Cache-Control: private, max-age=300` lets a browser keep an image up to 5 minutes after delete or logout (decision D-12) | decision D-12 | 2026-11-30 |
| AR-20-04 | T-20-34 | If the commit fails after the object is deleted, the row stays without its object; a retry completes the delete (`DeleteImageForGood` docblock) | plan 20-10 design | 2026-11-30 |
| AR-20-05 | T-20-02 | Migration trigger limits can be bypassed by the table owner, a superuser or `session_replication_role` (migration docblock) | plan 20-01 design | 2026-11-30 |

*Accepted risks do not resurface in future audit runs.*

---

## Informational Notes (not threats)

- Phase 23 D-11 changed the image model and route Partner handling on purpose (scoped 404 instead of 403). The replacement controls are covered by the Phase 23 register.
- Open code-review notes: IN-01 (delete action does not catch ModelNotFoundException), IN-02 (object left without row if the process dies between put and save), IN-03 (`kokpit-attachment:` token not stripped from alt text), IN-05 (no watchdog for a stalled upload). None removes a declared mitigation.
- Stale docblocks in `PruneImages.php` and `PruneKnowledgeImages.php` still say the image model denies Partners.

---

## Security Audit Trail

| Audit Date | Threats Total | Closed | Open | Run By |
|------------|---------------|--------|------|--------|
| 2026-11-30 | 43 | 43 | 0 | gsd-security-auditor |

---

## Sign-Off

- [x] All threats have a disposition (mitigate / accept / transfer)
- [x] Accepted risks documented in Accepted Risks Log
- [x] `threats_open: 0` confirmed
- [x] `status: verified` set in frontmatter

**Approval:** verified 2026-11-30
