---
phase: 19
review: 19-REVIEW.md
---

# Phase 19 review disposition

| Finding | Severity | Disposition | Note |
|---------|----------|-------------|------|
| WR-01 | warning | open | A stale editor can overwrite a classification-only change (folder, links, tags) made in another tab. |
| WR-02 | warning | open | `FolderName` trims ASCII whitespace only; the DB CHECK may reject Unicode spaces and the error surfaces as a 500. |
| WR-03 | warning | open | `CreateFolder` and `MoveFolder` do not map FK violation 23503 on a concurrently deleted parent. |
| IN-01 | info | open | SQLSTATE literals duplicated across four folder Actions. |
| IN-02 | info | open | A secret in a version title cannot be redacted. |
| IN-03 | info | open | A tag spelling-only change is reported as "no changes". |
| IN-04 | info | open | Post-commit rescan in `RedactVersion` is unguarded. |
