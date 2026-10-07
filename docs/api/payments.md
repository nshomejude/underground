# Payments API

Mobile-money payments through MTN MoMo and Orange Money. Most payments are started from their business endpoint (dues, registration, printing, project contribution); `POST /payments` only starts free-standing payments (purpose `donation`). After initiation the payer confirms the USSD prompt on the phone; poll `GET /payments/{id}` or subscribe to `payments.payment.*` webhooks.

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /payments | payments:read | Your payments |
| GET | /payments/{id} | payments:read | One payment intent |
| POST | /payments | payments:write | Start a donation: `purpose`, `amount_minor`, `msisdn`, optional `channel` (`mtn_momo`, `orange_money`; detected from the number when omitted) |

## Notes

- Cameroon numbers: `6XXXXXXXX`, optionally prefixed `237`/`+237`.
- Purposes across the platform: `registration`, `dues`, `plan_subscription`, `certificate_printing`, `card_printing`, `project_contribution`, `donation`.
- Provider callbacks arrive on `/webhooks/payments/{provider}/{intent}/{signature}` (internal; not for API clients). Pending intents are reconciled with the provider after 10 minutes and expire after 30.

## Example

```bash
curl -s -X POST https://fecapme.example/api/v1/payments \
  -H "Authorization: Bearer $FECAPME_KEY" -H "Idempotency-Key: $(uuidgen)" \
  -H "Content-Type: application/json" \
  -d '{"purpose":"donation","amount_minor":5000,"msisdn":"677123456"}'
```

```php
$intent = Http::withToken($key)->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
    ->post("$base/payments", ['purpose' => 'donation', 'amount_minor' => 5000, 'msisdn' => '699123456'])
    ->json('data');
```

Full schemas: `GET /api/v1/openapi.json`.
