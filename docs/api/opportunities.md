# Opportunities and deals API

B2B opportunities, responses, matchmaking and the deal pipeline.

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /opportunities, /opportunities/{id} | opportunities:read | Open opportunities |
| GET | /opportunities/{id}/matches | opportunities:read | Suggested matching members |
| GET | /opportunities/{id}/responses | opportunities:read | Responses (owner) |
| GET | /matches/opportunities | opportunities:read | Opportunities matched to you |
| POST | /opportunities | opportunities:write (tier 2) | Post |
| PATCH, DELETE | /opportunities/{id} | opportunities:write | Edit / remove |
| POST | /opportunities/{id}/status | opportunities:write | Close / reopen |
| POST | /opportunities/{id}/responses | opportunities:write | Respond |
| POST | /opportunities/{id}/responses/{responseId}/decision | opportunities:write | Accept / decline a response |
| GET | /deals, /deals/stats, /deals/{id} | deals:read | Your pipeline |
| POST | /deals | deals:write | Log a deal |
| POST | /deals/{id}/stage | deals:write | Move stage |
| GET | /matches | directory:read | Member matches |
| POST | /matches/feedback | matches:write | Rate a match |

## Example

```bash
curl -s -X POST https://fecapme.example/api/v1/deals/$ID/stage -H "Authorization: Bearer $FECAPME_KEY" \
  -H "Idempotency-Key: $(uuidgen)" -H "Content-Type: application/json" -d '{"stage":"won","value_minor":15000000}'
```

Full schemas: `GET /api/v1/openapi.json`.
