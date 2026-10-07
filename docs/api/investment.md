# Investment and financials API

Company funding rounds, investor interest and data-room access, and yearly financial reports.

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /investment-opportunities | investment:read | Published rounds |
| GET | /investment-opportunities/mine | investment:read | Your company's rounds |
| GET | /investment-opportunities/{opportunity} | investment:read | One round |
| GET | /investment-opportunities/{opportunity}/interests | investment:read | Interests (owner) |
| GET | /investment-opportunities/{opportunity}/documents/{document} | investment:read | Data-room document (granted investors) |
| GET | /investment-interests/mine | investment:read | Your interests as investor |
| POST | /investment-opportunities | investment:write | Create a round draft |
| PATCH | /investment-opportunities/{opportunity} | investment:write | Edit draft |
| POST | /investment-opportunities/{opportunity}/publish | investment:write | Publish (subject to staff moderation) |
| POST | /investment-opportunities/{opportunity}/close | investment:write | Close |
| PUT, DELETE | /investment-opportunities/{opportunity}/follow | investment:write | Follow / unfollow |
| POST | /investment-opportunities/{opportunity}/interests | investment:write | Express interest (approved investors) |
| POST | /investment-opportunities/{opportunity}/interests/{interest}/decision | investment:write | Owner grants or declines document access |
| GET | /companies/me/financials, /companies/me/financials/{year} | financials:read | Your annual reports |
| PUT | /companies/me/financials/{year} | financials:write | Create or correct a report |
| POST | /companies/me/financials/{year}/submit | financials:write | Submit for review |
| DELETE | /companies/me/financials/{year} | financials:write | Delete a draft |
| GET | /analytics/company-growth | financials:read + staff/partner | Aggregated growth |

## Example

```bash
curl -s -X PUT https://fecapme.example/api/v1/companies/me/financials/2025 -H "Authorization: Bearer $FECAPME_KEY" \
  -H "Idempotency-Key: $(uuidgen)" -H "Content-Type: application/json" \
  -d '{"revenue_minor":125000000,"net_profit_minor":9000000,"currency":"XAF"}'
```

Full schemas: `GET /api/v1/openapi.json`.
