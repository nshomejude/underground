# Fees and printing API

The FECAPME fee schedule (registration fee per tier, membership fee per tier via the dues schedule, printing prices in FCFA) and printed-document requests (certificate on security paper, framed certificate, membership card).

All paths are relative to `/api/v1`. Reads support `ETag`/`If-None-Match`; lists are cursor-paginated; send `Idempotency-Key` on writes. Errors are RFC 7807 (see [getting-started](getting-started.md)).

| Method | Path | Scope | Purpose |
|---|---|---|---|
| GET | /fees | public | Fee schedule |
| GET | /print-requests/options | printing:read | Printable documents and prices |
| GET | /print-requests | printing:read | Your print requests |
| GET | /print-requests/{id} | printing:read | One request |
| POST | /print-requests | printing:write | Order and start payment: `document` (`membership_certificate`, `petition_certificate`, `membership_card`), `fee_code`, `delivery_method` (`pickup`/`delivery` + address and phone), `msisdn`, optional `channel` |
| POST | /print-requests/{id}/pay | printing:write | Pay by mobile money (`msisdn`, `channel`) |
| POST | /print-requests/{id}/cancel | printing:write | Cancel an unpaid request |
| GET | /admin/fees | fees:read + staff | Staff view of the schedule |
| PUT | /admin/fees/tiers/{slug} | fees:write + staff | Set a tier's registration fee |
| PUT | /admin/fees/prices/{code} | fees:write + staff | Set a printing price |
| GET | /admin/print-requests | printing:read + staff | Fulfilment queue |
| POST | /admin/print-requests/{id}/status | printing:write + staff | Advance fulfilment status |

## Notes

Fee codes: `registration_fee`, `membership_fee`, `certificate_print_security_paper` (default 10,000 FCFA), `certificate_print_framed` (25,000 FCFA), `card_print` (5,000 FCFA). Registration fees per tier are seeded at 0 until staff set them.

## Example

```bash
curl -s -X POST https://fecapme.example/api/v1/print-requests -H "Authorization: Bearer $FECAPME_KEY" \
  -H "Idempotency-Key: $(uuidgen)" -H "Content-Type: application/json" \
  -d '{"document":"membership_certificate","fee_code":"certificate_print_framed","delivery_method":"pickup","msisdn":"677123456"}'
```

Full schemas: `GET /api/v1/openapi.json`.
