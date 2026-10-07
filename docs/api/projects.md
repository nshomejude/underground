# Projects API

Projects transparency: funding, KPIs, beneficiaries, updates, contributions and expenses.

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /projects, /projects/{project} | projects:read | Public projects and funding |
| GET | /projects/{project}/updates, contributions, expenses, beneficiaries | projects:read | Transparency data |
| POST | /projects/{id}/contributions | projects:contribute | Contribute by mobile money (500 to 50,000,000 FCFA) |
| PATCH | /projects/{id}/funding | projects:write + staff | Funding goal |
| POST | /projects/{id}/status | projects:write + staff | Status transition |
| POST | /projects/{id}/updates | projects:write + staff | Publish an update |
| POST | /projects/{id}/expenses | projects:write + finance | Record an expense (above 1,000,000 FCFA a second finance admin must approve) |
| POST | /projects/{id}/kpis, /projects/{id}/kpis/{kpi}/readings | projects:write + staff | KPIs and readings |
| PUT | /projects/{id}/beneficiaries | projects:write + staff | Beneficiary counts |

## Example

```bash
curl -s -X POST https://fecapme.example/api/v1/projects/12/contributions -H "Authorization: Bearer $FECAPME_KEY" \
  -H "Idempotency-Key: $(uuidgen)" -H "Content-Type: application/json" -d '{"amount_minor":10000,"msisdn":"677123456"}'
```

Full schemas: `GET /api/v1/openapi.json`.
