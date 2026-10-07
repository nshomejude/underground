# Network, profile, messaging and plans API

Directory, profile, connections, messaging, membership plans and verification status.

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /directory, /directory/{slug}, /directory/matches | directory:read | Member directory |
| GET, PATCH | /profile | profile:read / profile:write | Your profile |
| GET | /connections | connections:read | Connections |
| POST, DELETE | /connections, /connections/{id}/respond, /connections/{id} | connections:write (tier 2, verified) | Request, respond, remove |
| GET | /conversations, /conversations/{c}/messages | messages:read | Messages |
| POST | /conversations/{c}/messages, .../read, .../messages/{m}/report | messages:write (tier 2, verified) | Send, mark read, report |
| GET | /plans, /plan-requests | plans:read | Plans and change requests |
| POST, DELETE | /plan-requests, /plan-requests/{id} | plans:write | Request / withdraw a plan change |
| GET | /verification/status | verification:read | Verification status |

## Example

```bash
curl -s "https://fecapme.example/api/v1/directory?limit=50" -H "Authorization: Bearer $FECAPME_KEY"
```

Full schemas: `GET /api/v1/openapi.json`.
