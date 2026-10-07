# Proposals and motions API

Member proposals (co-signed, reviewed by staff, promoted to motions) and motion voting.

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /proposals | proposals:read | List |
| GET | /proposals/{proposal} | proposals:read | One |
| GET | /proposals/{proposal}/comments | proposals:read | Discussion |
| POST | /proposals | proposals:write | Draft |
| PUT | /proposals/{proposal} | proposals:write | Edit draft |
| POST | /proposals/{proposal}/submit | proposals:write | Submit |
| POST, DELETE | /proposals/{proposal}/support | proposals:write | Co-sign / withdraw |
| POST | /proposals/{proposal}/comments | proposals:write | Comment |
| POST | /proposals/{proposal}/comments/{comment}/report | proposals:write | Report a comment |
| GET | /motions, /motions/{motion} | motions:read | Motions and results |
| POST | /motions/{motion}/votes | motions:vote | Vote (identity verified) |
| POST, PUT | /motions, /motions/{motion}, .../publish, .../cancel | motions:create | Open and manage motions (tier 3, verified) |

## Example

```bash
curl -s -X POST https://fecapme.example/api/v1/proposals/$ID/support -H "Authorization: Bearer $FECAPME_KEY" -H "Idempotency-Key: $(uuidgen)"
```

Full schemas: `GET /api/v1/openapi.json`.
