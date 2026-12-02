# Phase 24: Knowledge Center MCP Server - Discussion Log

> **Audit trail only.** Do not use as input to planning, research, or execution agents.
> Decisions are captured in CONTEXT.md — this log preserves the alternatives considered.

**Date:** 2026-12-02
**Phase:** 24-knowledge-center-mcp-server
**Areas discussed:** Transport and authentication, Tool set, Visibility and sensitive articles, Limits, audit and resilience

---

## Transport and authentication

| Option | Description | Selected |
|--------|-------------|----------|
| Remote HTTP endpoint | Streamable HTTP inside the Laravel app | ✓ |
| Local stdio | artisan command, bypasses token and limits | |
| Both | Two security surfaces | |

**User's choice:** Remote HTTP endpoint; Sanctum token with new ability; Admin only (Partner refused); existing token management with new abilities.
**Notes:** OAuth 2.1 and a dedicated MCP screen were offered and not chosen.

---

## Tool set

| Option | Description | Selected |
|--------|-------------|----------|
| search_knowledge | Same search as the panel | ✓ |
| get_article | Returns the Phase 23 canonical export | ✓ |
| list_folders_and_tags | Folder tree and knowledge tags | ✓ |
| list_recent | Recently changed knowledge | ✓ |
| Create all post types (free-text addition) | No file upload | ✓ |

**User's choice:** All four read tools plus creating all kinds of posts without uploading files. Export as content; incidents and retrospectives as articles; tools only.
**Notes:** The create tool was a free-text addition that widened the phase from read to write. Follow-ups: writes go through `SaveArticle`; create and update (not create only); all kinds, sharing never set; separate `knowledge:write` ability with idempotency and rate limit.

---

## Visibility and sensitive articles

| Option | Description | Selected |
|--------|-------------|----------|
| Sensitive hidden everywhere as 404 | Matches export | ✓ |
| Visible in search, unreadable | Reveals existence | |
| Admin reads all | Contradicts AI export rule | |

**User's choice:** Hidden as 404; ambiguous secret findings refused with no MCP override; client and project links settable, sharing never; no history, archive or images.

---

## Limits, audit and resilience

| Option | Description | Selected |
|--------|-------------|----------|
| Reuse api-read / api-write | Per token | ✓ |
| Own MCP limiters | | |

**User's choice:** Reuse existing limiters; pages of 20 with a body ceiling and no truncation; writes logged (metadata only), reads not; Czech error messages from `lang/cs`.

---

## Clients, projects and tasks (added mid-discussion)

**User's request:** MCP must be able to read projects, tasks and clients.
**User's choice:** New `crm:read` ability; same fields as the REST lookups; list and get tools for all three; read only.

---

## Tags (added mid-discussion)

**User's request:** MCP must also manage tags within knowledge and incidents.
**User's choice:** list existing tags (with article counts), create a tag, attach and detach on an article; one shared knowledge tag list for all kinds. Rename and delete not chosen.

---

## Tasks and comments (added mid-discussion)

**User's request:** MCP can create tasks and write comments on them.
**User's choice:** create and update tasks plus comments (widened beyond the recommended create-only); comments always internal; author is the token's Admin with normal notifications; new `crm:write` ability with idempotency.

---

## Claude's Discretion

MCP package choice, tool and argument names, pagination mechanics, body ceiling value, idempotency key transport, incident row input shape.

## Deferred Ideas

REST API for knowledge, Partner MCP access, OAuth, resources and prompts, MCP screen, history/archive/delete/images over MCP, override of ambiguous guard findings, logging reads.
