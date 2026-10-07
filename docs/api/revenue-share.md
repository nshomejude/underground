# Revenue share API (finance staff, operator)

FECAPME / Opesware revenue split. Opesware receives 72% of registration, membership (dues) and plan-subscription payments and 100% of printing payments; FECAPME keeps the rest, plus 100% of project contributions and donations. Refunds produce mirrored negative allocations. Scopes are staff scopes checked by `revenue_share.key`: finance staff read and write; an operator user reads only its own beneficiary.

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /revenue-share/summary | revenue_share:read | Totals by beneficiary and purpose |
| GET | /revenue-share/allocations | revenue_share:read | Per-payment allocations |
| GET | /revenue-share/settlements | revenue_share:read | Settlements paid to the operator |
| GET | /revenue-share/rules | revenue_share:read | Versioned split rules |
| GET | /revenue-share/statements/{beneficiary} | revenue_share:read | Statement (due, settled, balance) |
| POST | /revenue-share/settlements | revenue_share:write (finance) | Record a settlement: amount, method `bank`, `mtn`, `orange` or `cash`, reference |

## Example

```bash
curl -s "https://fecapme.example/api/v1/revenue-share/statements/opesware" -H "Authorization: Bearer $KEY"
```

Full schemas: `GET /api/v1/openapi.json`.
