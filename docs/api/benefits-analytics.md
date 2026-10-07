# Benefits and analytics API

Partner benefits, voucher claims and redemption; aggregated FECAPME analytics.

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /benefits | benefits:read | Active benefits |
| GET | /benefits/{benefit} | benefits:read | One |
| GET | /vouchers/me | benefits:read | Your vouchers |
| POST | /benefits/{benefit}/claim | benefits:write | Claim a voucher |
| POST | /vouchers/redeem | benefits:redeem | Redeem a voucher code (partner operator account or staff only) |
| GET | /transparency | public | Public transparency figures (small groups suppressed) |
| GET | /analytics/{section} | analytics:read (tier 3) | Aggregated analytics section |

## Example

```bash
curl -s -X POST https://fecapme.example/api/v1/vouchers/redeem -H "Authorization: Bearer $PARTNER_KEY" \
  -H "Idempotency-Key: $(uuidgen)" -H "Content-Type: application/json" -d '{"code":"<voucher code>"}'
```

Full schemas: `GET /api/v1/openapi.json`.
