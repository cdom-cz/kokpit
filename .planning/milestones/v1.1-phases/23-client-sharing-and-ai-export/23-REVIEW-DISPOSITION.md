---
phase: 23
review: 23-REVIEW.md
titles: json
findings:
  - id: WR-01
    severity: warning
    disposition: fixed
    title: "Sharing reports success although the Partner cannot see the article"
  - id: WR-02
    severity: warning
    disposition: fixed
    title: "A Partner can still fetch images that were removed or redacted from a shared article"
  - id: WR-03
    severity: warning
    disposition: fixed
    title: "MCP writes to a shared article reach the client at once, and a withdrawal over MCP is silent"
  - id: WR-04
    severity: warning
    disposition: fixed
    title: "The panel exports a sub-page of a sensitive incident, which MCP refuses"
  - id: IN-01
    severity: info
    disposition: open
    title: "The database backstop is weaker than the sharing rules"
  - id: IN-02
    severity: info
    disposition: open
    title: "The view policies answer for the signed-in user, not for the user passed to the Gate"
  - id: IN-03
    severity: info
    disposition: open
    title: "Sharing is not bound to the content the Admin was looking at"
  - id: IN-04
    severity: info
    disposition: open
    title: "The app-wide error pages carry one generic wording and are duplicated"
open: 4
total: 8
recorded: 2026-12-03T13:15:13.177Z
---

# Phase 23: Code Review Disposition

| Finding | Severity | Disposition | Source |
|---------|----------|-------------|--------|
| WR-01 | warning | fixed | c0a5440b |
| WR-02 | warning | fixed | e02bd2dc |
| WR-03 | warning | fixed | 3364408d |
| WR-04 | warning | fixed | quick 261203-n0y: 87001629a0428caaf6e3c97c5c27cd9391c9ecc6, fd437c22 |
| IN-01 | info | open | - |
| IN-02 | info | open | - |
| IN-03 | info | open | - |
| IN-04 | info | open | - |

Dispositions: `open` (recorded, not yet triaged), `fixed`, `skipped`, `deferred`.
Set `deferred` by hand and put the reason in the Source cell; both are preserved. A `|` in the reason is kept as prose and escaped on the next run.
Re-running the gate keeps every row it can. A row the current review no longer reports is kept and its Source cell flagged, so a finding does not leave this record silently. ONE exception: when a finding id is REUSED by a different finding, the earlier decision cannot keep a row — the id is taken — and it is dropped. A RECORDED decision (anything but `open`) is named on the console when that happens; a row still at `open` is replaced silently, because `open` records no decision to lose.
