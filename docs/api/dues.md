# Dues and subscriptions API

Annual membership dues invoices (cotisations) and plan subscriptions.

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /dues | dues:read | Your dues invoices |
| GET | /dues/{id} | dues:read | One invoice |
| POST | /dues/{id}/pay | dues:write | Pay by mobile money: `msisdn` (Cameroon), optional `channel` |
| GET | /subscriptions/me | subscriptions:read | Your plan subscriptions |
| POST | /plans/{id}/checkout | plans:write | Buy a plan period (mobile money) |

## Example

```js
const r = await fetch(`${base}/dues/${id}/pay`, { method: 'POST',
  headers: { ...auth, 'Idempotency-Key': crypto.randomUUID(), 'Content-Type': 'application/json' },
  body: JSON.stringify({ msisdn: '699123456' }) });
const { data } = await r.json(); // then poll /payments/{intent id}
```

Full schemas: `GET /api/v1/openapi.json`.
