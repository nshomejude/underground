# Companies API

The member company registry: profile, catalogue, people and branches.

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /companies | companies:read | Search approved companies |
| GET | /companies/{company} | companies:read | Public company profile |
| GET | /companies/{company}/{records} | companies:read | Products, people, branches |
| GET | /companies/me | companies:read | Your company |
| POST | /companies | companies:write | Register your company |
| PATCH | /companies/me | companies:write | Update it |
| POST | /companies/me/{records} | companies:write | Add a record |
| PATCH | /companies/me/{records}/{id} | companies:write | Edit a record |
| DELETE | /companies/me/{records}/{id} | companies:write | Remove a record |

## Example

```bash
curl -s "https://fecapme.example/api/v1/companies?limit=20" -H "Authorization: Bearer $FECAPME_KEY"
```

Full schemas: `GET /api/v1/openapi.json`.
