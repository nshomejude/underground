# Petitions API

Member petitions, signatures and verifiable PDF certificates (QR code to `/verify/{token}`).

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /petitions | petitions:read | List |
| GET | /petitions/{id} | petitions:read | One |
| GET | /petitions/{id}/certificate | petitions:read | Petition record certificate (PDF) |
| GET | /petitions/{id}/participation-certificate | petitions:read | Your signatory certificate (PDF) |
| POST | /petitions | petitions:write | Start a petition (moderated) |
| POST | /petitions/{id}/signatures | petitions:write | Sign |
| DELETE | /petitions/{id}/signatures | petitions:write | Revoke your signature |

## Example

```bash
curl -s https://fecapme.example/api/v1/petitions/$ID/participation-certificate -H "Authorization: Bearer $FECAPME_KEY" -o certificate.pdf
```

Full schemas: `GET /api/v1/openapi.json`.
