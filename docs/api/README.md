# FECAPME API v1

The FECAPME ERP is **API-first**: every capability exposed in the web application is first a versioned
`/api/v1` endpoint, and the web pages call the same command and query handlers. The API is a product:
keys, scopes, tiers, quotas, webhooks, and a machine-readable OpenAPI document.

| What | Where |
|---|---|
| Base URL | `https://<host>/api/v1` |
| OpenAPI 3 document | `GET /api/v1/openapi.json` (public, generated from every registered operation) |
| Developer portal | `/developers` (public) and `/account/api` (your keys, usage and webhooks) |
| Quick start | [getting-started.md](getting-started.md) |
| Webhooks | [webhooks.md](webhooks.md) |

## Conventions at a glance

| Topic | Rule |
|---|---|
| Authentication | `Authorization: Bearer <api key>`; the key owner must be an approved member with a verified email. |
| Authorization | One scope per route (`api.scope:<scope>`). Missing scope gives `403` problem+json. |
| Rate limits | Per key, per minute, by tier (60 / 300 / 1200; guests 30 per IP). `429` when exceeded. |
| Quota | Monthly per tier (50k / 500k / 5M). Headers `X-Quota-Limit`, `X-Quota-Remaining`. |
| Idempotency | Send `Idempotency-Key` on every `POST`/`PUT`/`PATCH`/`DELETE`. |
| Pagination | Cursor-based: `?limit=` (default 25, max 100) and `?cursor=`. |
| Caching | Read endpoints return a strong `ETag`; send `If-None-Match` to get `304`. |
| Errors | RFC 7807 `application/problem+json`. |
| Money | Integer minor units in `*_minor` plus `currency` (default `XAF`, no minor unit: 5000 XAF = `5000`). |
| Ids | Strings (ULIDs) unless documented as integers. |
| Timestamps | ISO-8601 with offset. |

## Domain reference

| Domain | Page | Scopes |
|---|---|---|
| Payments (MTN MoMo, Orange Money) | [payments.md](payments.md) | `payments:read`, `payments:write` |
| Fees and printing | [fees-printing.md](fees-printing.md) | `fees:read`, `fees:write` (staff), `printing:read`, `printing:write` |
| Dues and subscriptions | [dues.md](dues.md) | `dues:read`, `dues:write`, `subscriptions:read`, `plans:write` |
| Companies | [companies.md](companies.md) | `companies:read`, `companies:write` |
| Investment and financials | [investment.md](investment.md) | `investment:read|write`, `financials:read|write` |
| Proposals and motions | [governance.md](governance.md) | `proposals:read|write`, `motions:read|vote|create` |
| Petitions | [petitions.md](petitions.md) | `petitions:read`, `petitions:write` |
| Benefits and analytics | [benefits-analytics.md](benefits-analytics.md) | `benefits:read|write|redeem`, `analytics:read` |
| Opportunities and deals | [opportunities.md](opportunities.md) | `opportunities:read|write`, `deals:read|write`, `matches:write` |
| Network, profile, messaging, plans | [network.md](network.md) | `directory:read`, `profile:*`, `connections:*`, `messages:*`, `plans:*`, `verification:read` |
| Projects | [projects.md](projects.md) | `projects:read`, `projects:contribute`, `projects:write` (staff) |
| Accounting (staff) | [accounting.md](accounting.md) | `accounting:read`, `accounting:write` |
| Revenue share (staff, operator) | [revenue-share.md](revenue-share.md) | `revenue_share:read`, `revenue_share:write` |

## Versioning and changelog policy

- The version is in the path (`/api/v1`). Within v1 we only make **additive** changes: new endpoints,
  new optional request fields, new response fields, new enum values on fields documented as open, new
  webhook event types.
- Breaking changes (removing or renaming a field, tightening validation, changing a status code) ship in
  a new major version (`/api/v2`) and v1 stays available for at least 12 months after v2 is announced.
- Webhook event types carry their own version suffix (`.v1`). A breaking payload change ships as `.v2`;
  both are delivered in parallel during the deprecation window.
- Deprecations are announced on `/developers`, in this changelog, and with a `Deprecation` /
  `Sunset` response header on affected operations.
- Clients must ignore unknown fields and unknown event types.

### Changelog

| Date | Change |
|---|---|
| 2026-10 | v1 ERP release: payments, fees and printing, dues, companies, investment and financials, proposals, petitions, benefits, analytics, opportunities, projects, accounting and revenue share. OpenAPI covers every `/api/v1` operation with unique `operationId`s. |
