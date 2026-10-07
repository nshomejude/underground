# Getting started with the FECAPME API

## 1. Get a key

1. Sign in as an approved member with a verified email.
2. Go to **Account > API** (`/account/api`) and click **Create key**. Name it after the integration.
3. Copy the key now. Only its SHA-256 hash is stored; it cannot be shown again. Use **Rotate** to
   replace it, **Revoke** to disable it. A member may hold up to 10 keys.

[screenshot: /account/api key list with Create, Rotate and Revoke buttons]

The scopes a key may carry depend on your membership **tier rank** (a rank gets its own scopes plus all
lower ranks'). Scopes marked "verified" also need an identity-verified member.

## 2. Tiers, scopes and limits

Membership tiers and their rank (config `network.tier_ranks`; several tiers share a rank):

| Tier (slug) | Rank | Public application |
|---|---|---|
| Micro/Small Enterprise (`micro-small-enterprise`) | 1 | yes |
| Startup (`startup`) | 1 | yes |
| Standard Company (`standard-company`) | 2 | yes |
| Cooperative/Association (`cooperative-association`) | 2 | yes |
| Institutional/Corporate Partner (`institutional-partner`) | 3 | yes (reviewed) |
| Honorary/Special (`honorary-special`) | 3 | no, assigned by staff |

`GET /api/v1/membership/tiers` lists the tiers open to applications (with `certificate_title` and
`self_apply`); applying for `honorary-special` is rejected with `422`.

| Tier rank | Requests/min | Monthly quota | Scopes added at this rank |
|---|---|---|---|
| guest (no key) | 30 per IP | n/a | public endpoints only (`/openapi.json`, content, `/transparency`, `/fees`, membership tiers and applications) |
| 1 | 60 | 50,000 | `directory:read`, `profile:read|write`, `connections:read`, `messages:read`, `motions:read`, `motions:vote` (verified), `verification:read`, `plans:read|write`, `payments:read|write`, `fees:read`, `fees:write` (staff only at runtime), `printing:read|write`, `dues:read|write`, `subscriptions:read`, `companies:read|write`, `investment:read|write`, `financials:read|write`, `proposals:read|write`, `petitions:read|write`, `benefits:read|write|redeem`, `opportunities:read`, `deals:read|write`, `matches:write`, `projects:read|contribute|write` |
| 2 | 300 | 500,000 | `connections:write` (verified), `messages:write` (verified), `webhooks:manage`, `opportunities:write` |
| 3 | 1,200 | 5,000,000 | `motions:create` (verified), `analytics:read` |
| staff | finance gate | n/a | `accounting:read|write`, `revenue_share:read|write` (staff scopes, checked by dedicated middleware) |

Notes: `fees:write`, `projects:write` and `benefits:redeem` are grantable at tier 1, but their endpoints
additionally require the key owner to be staff (or, for `benefits:redeem`, the partner's operator account).

## 3. First call

```bash
curl -s https://fecapme.example/api/v1/dues \
  -H "Authorization: Bearer $FECAPME_KEY" \
  -H "Accept: application/json"
```

```php
$res = Http::withToken(getenv('FECAPME_KEY'))->acceptJson()
    ->get('https://fecapme.example/api/v1/dues');
$invoices = $res->json('data');
```

```js
const res = await fetch('https://fecapme.example/api/v1/dues', {
  headers: { Authorization: `Bearer ${process.env.FECAPME_KEY}`, Accept: 'application/json' },
});
const { data, meta } = await res.json();
```

## 4. Writes and idempotency

Every unsafe request should carry an `Idempotency-Key` (any unique string up to 255 chars, e.g. a UUID).

- Same key, same actor, same payload: the stored result is replayed; nothing is executed twice.
- Same key, different payload: `422` `idempotency-key-reused`.
- Same key while the first request is still running: `409` `idempotency-key-in-progress` (retry later).

```bash
curl -s -X POST https://fecapme.example/api/v1/dues/01JD.../pay \
  -H "Authorization: Bearer $FECAPME_KEY" \
  -H "Idempotency-Key: 6f1c2b9e-7d0a-4c55-9a1e-2c1d3f4a5b6c" \
  -H "Content-Type: application/json" \
  -d '{"msisdn":"677123456","channel":"mtn_momo"}'
```

Always retry network failures with the **same** key.

## 5. Pagination

Lists return `data` plus `meta: {limit, has_more, next_cursor}` (`next_cursor` is null on the last page).

```bash
curl -s "https://fecapme.example/api/v1/companies?limit=50&cursor=$NEXT" -H "Authorization: Bearer $FECAPME_KEY"
```

```js
let cursor = null, all = [];
do {
  const url = new URL('https://fecapme.example/api/v1/companies');
  url.searchParams.set('limit', '100');
  if (cursor) url.searchParams.set('cursor', cursor);
  const page = await (await fetch(url, { headers })).json();
  all.push(...page.data);
  cursor = page.meta?.next_cursor ?? null;
} while (cursor);
```

An invalid or tampered cursor returns `400` problem+json.

## 6. ETags

```bash
curl -si https://fecapme.example/api/v1/projects -H "Authorization: Bearer $FECAPME_KEY" | grep ETag
curl -si https://fecapme.example/api/v1/projects -H "Authorization: Bearer $FECAPME_KEY" \
  -H 'If-None-Match: "<etag>"'   # 304 Not Modified, empty body
```

## 7. Errors (RFC 7807)

```json
{
  "type": "https://fecapme.example/problems/insufficient-scope",
  "title": "Forbidden",
  "status": 403,
  "detail": "This API key lacks the dues:write scope."
}
```

The machine-readable error code is the last path segment of `type` (here `insufficient-scope`).
Validation errors add an `errors` extension member (field => messages).

| Status | Typical `type` slug | Meaning |
|---|---|---|
| 400 | `invalid-cursor` | Bad pagination cursor |
| 401 | `unauthenticated` | Missing, invalid or expired key (`WWW-Authenticate: Bearer`) |
| 403 | `membership-required`, `insufficient-scope`, `forbidden` | Owner not approved, scope missing, staff-only action |
| 404 | `not-found` | Resource does not exist **or** you may not know it exists |
| 409 | `idempotency-key-in-progress`, business conflicts | Retry later / state does not allow it |
| 422 | `validation-failed`, `idempotency-key-reused`, rule violations | Fix the request; `errors` lists fields |
| 429 | `too-many-requests`, quota exhausted | Back off (`Retry-After`) |

## 8. Metering

Every authenticated call is counted against the monthly quota of the key owner's tier. Responses carry
`X-Quota-Limit` and `X-Quota-Remaining`. Usage per key and per day is shown at `/account/api/usage`.

[screenshot: /account/api/usage chart]

## 9. Webhooks

See [webhooks.md](webhooks.md).
