# Phase 23: Client Sharing and AI Export - Discussion Log

> **Audit trail only.** Do not use as input to planning, research, or execution agents.
> Decisions are captured in CONTEXT.md — this log preserves the alternatives considered.

**Date:** 2026-11-29
**Phase:** 23-client-sharing-and-ai-export
**Areas discussed:** Sharing switch and withdrawal, Partner list and reading, AI export format, Copy as Markdown and refusal

---

## Sharing switch and withdrawal

| Option | Description | Selected |
|--------|-------------|----------|
| Header action on the view screen | Confirmation dialog, no versioning side effects | ✓ |
| Switch in the edit form | Goes through SaveArticle, mixes with versions | |
| Bulk from the list only | Missing on the detail | |

**User's choice:** Header action. Automatic withdrawal on sensitive, client change or kind change. Partner always sees the current version. Archived shared article is hidden, flag stays.

---

## Partner list and reading

| Option | Description | Selected |
|--------|-------------|----------|
| Title, project, change date | Flat list, title filter only | ✓ |
| Title and date only | Minimal | |
| With full text | Larger attack surface | |

**User's choice:** Title, project, change date; separate "Znalosti" menu item always shown; images through the existing route with policy by article; an article of an invisible project is fully hidden.

---

## AI export format

| Option | Description | Selected |
|--------|-------------|----------|
| Content metadata with names | No UUID relations, no sensitive flag | ✓ |
| Minimum metadata | Less context for AI | |
| Everything incl. ids | Exposes internals | |

**User's choice:** Content metadata with names, body unchanged (image references kept), all non-sensitive kinds including incidents, one composing class as source of truth.

---

## Copy as Markdown and refusal

| Option | Description | Selected |
|--------|-------------|----------|
| Same as task detail (modal with preview and copy) | No new route | ✓ |
| Server route plus JS copy | New HTTP route | |
| Route plus .md download | Out of AI-02 scope | |

**User's choice:** Same pattern as the task detail. 403 for sensitive, 404 for missing. For a sensitive article the action is visible but disabled with a tooltip (amends roadmap criterion 5, which says the action is not offered).

---

## Claude's Discretion

Class names, Czech wording, icons, YAML escaping helper, hook point for automatic withdrawal.

## Deferred Ideas

`.md` download and export route, published-version sharing, client notification on share, Partner search.
