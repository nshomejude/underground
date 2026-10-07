# Webhooks

Webhooks push domain events to your HTTPS endpoint. Managing endpoints needs tier rank 2
(`webhooks:manage`); receiving a given event type needs the scope listed in the catalogue below. You only
receive events that belong to you (payloads carrying a `member_id` are filtered by ownership).

## Managing endpoints

Web UI: **Account > API > Webhooks** (`/account/api/webhooks`). Up to 5 endpoints per member.

- **Add endpoint**: URL + the event types to subscribe to. The signing secret is shown once.
- **Rotate secret**, **Edit**, **Delete**.
- **Deliveries**: status, HTTP code, latency, last error; **Replay** any delivery.

[screenshot: /account/api/webhooks/{endpoint} delivery log with Replay buttons]

HTTPS is required in production; private, loopback and link-local targets are always refused, redirects
are not followed, and the connection is pinned to the validated IP (DNS-rebinding protection).

## Request format

```
POST <your url>
Content-Type: application/json
User-Agent: FECAPME-Webhooks/1.0
X-FECAPME-Event: dues.invoice.paid.v1
X-FECAPME-Event-Id: 9b2f...            (stable across retries: use it to deduplicate)
X-FECAPME-Delivery: 1842
X-FECAPME-Signature: t=1791360000,v1=5d41402abc4b2a76b9719d911017c592...

{"id":"9b2f...","type":"dues.invoice.paid.v1","created_at":"2026-10-07T09:12:44+01:00","data":{...}}
```

> **Legacy headers (deprecated).** Before the platform was renamed to FECAPME the headers were named
> `X-Underground-Event`, `X-Underground-Event-Id`, `X-Underground-Delivery` and `X-Underground-Signature`.
> They are still sent alongside the `X-FECAPME-*` headers, with identical values, while the
> `api.webhooks.legacy_headers` setting (env `WEBHOOKS_LEGACY_HEADERS`, default `true`) is on. Move your
> receiver to the `X-FECAPME-*` names; the legacy copies will be switched off in a later release.

## Verifying the signature

The signature is `HMAC-SHA256(secret, "{t}.{raw body}")`, hex-encoded. Reject timestamps older than
5 minutes. Always verify against the **raw** request body.

```php
function fecapme_verify(string $secret, string $header, string $body, int $tolerance = 300): bool {
    if (!preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $header, $m)) return false;
    if (abs(time() - (int) $m[1]) > $tolerance) return false;
    return hash_equals(hash_hmac('sha256', $m[1].'.'.$body, $secret), $m[2]);
}
$ok = fecapme_verify(getenv('WEBHOOK_SECRET'), $_SERVER['HTTP_X_FECAPME_SIGNATURE'] ?? '', file_get_contents('php://input'));
```

```js
import crypto from 'node:crypto';
export function verify(secret, header, rawBody, tolerance = 300) {
  const m = /^t=(\d+),v1=([a-f0-9]{64})$/.exec(header || '');
  if (!m || Math.abs(Date.now() / 1000 - Number(m[1])) > tolerance) return false;
  const expected = crypto.createHmac('sha256', secret).update(`${m[1]}.${rawBody}`).digest('hex');
  return crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(m[2]));
}
```

## Retries

Answer any `2xx` within 10 seconds. Otherwise the delivery is retried up to 6 attempts in total, waiting
1 min, 5 min, 30 min, 2 h, then 6 h. Unsafe URLs are not retried. Delivery is at-least-once and not
ordered: deduplicate on `X-FECAPME-Event-Id` and use the payload timestamps.

## Event catalogue

Amounts are integer minor units; ids are strings unless marked `int`.

| Event | Scope | `data` payload |
|---|---|---|
| `payments.payment.initiated.v1` | payments:read | `intent_id, purpose, payable_type, payable_id, member_id (int|null), amount_minor, currency, channel, provider` |
| `payments.payment.succeeded.v1` | payments:read | initiated fields + `provider_transaction_id, succeeded_at` |
| `payments.payment.failed.v1` | payments:read | initiated fields + `reason` |
| `payments.payment.refunded.v1` | payments:read | succeeded fields + `refunded_amount_minor, refunded_at` |
| `fees.registration.invoiced.v1` | fees:read | `invoice_id, member_id (int|null), amount_minor, currency, application_reference, tier` |
| `fees.registration.paid.v1` | fees:read | `invoice_id, member_id, amount_minor, currency, intent_id` |
| `printing.request.created.v1` | printing:read | `request_id, member_id, document, fee_code, amount_minor, currency` |
| `printing.request.paid.v1` | printing:read | `request_id, member_id, fee_code, amount_minor, currency, intent_id` |
| `printing.request.status_changed.v1` | printing:read | `request_id, member_id, from, to, note|null` |
| `dues.invoice.issued.v1` | dues:read | `invoice_id, member_id, company_id (int|null), year, amount_minor, currency, due_date` |
| `dues.invoice.paid.v1` | dues:read | `invoice_id, member_id, company_id, amount_minor, currency, intent_id, paid_at` |
| `plans.subscription.activated.v1` | subscriptions:read | `subscription_id, member_id, plan_id (int), period_start, period_end, amount_minor, currency, intent_id|null` |
| `companies.company.registered.v1` | companies:read | `company_id (int), member_id (int), name, sector_slugs[], region` |
| `companies.company.updated.v1` | companies:read | `company_id, member_id` |
| `companies.financials.submitted.v1` | financials:read | `company_id, member_id|null, fiscal_year, revenue_minor|null, net_profit_minor|null, currency, revision` (keep the highest revision) |
| `investment.opportunity.published.v1` | investment:read | `opportunity_id, company_id, member_id|null, instrument, amount_sought_minor, currency` |
| `investment.interest.expressed.v1` | investment:read | `interest_id, opportunity_id, company_id, member_id (investor), wants_documents` |
| `investment.access.granted.v1` | investment:read | `interest_id, opportunity_id, company_id, member_id (investor)` |
| `governance.proposal.submitted.v1` | proposals:read | `proposal_id, member_id` |
| `governance.proposal.reviewed.v1` | proposals:read | `proposal_id, member_id, decision, status, reviewer_id, reason|null` |
| `governance.proposal.promoted.v1` | proposals:read | `proposal_id, motion_id, member_id` |
| `petitions.petition.opened.v1` | petitions:read | `petition_id, member_id` |
| `petitions.petition.signed.v1` | petitions:read | `petition_id, member_id` |
| `benefits.voucher.claimed.v1` | benefits:read | `voucher_id, benefit_id, member_id, partner_id` |
| `benefits.voucher.redeemed.v1` | benefits:read | `voucher_id, benefit_id, member_id, partner_id, redeemed_by` |
| `network.opportunity.created.v1` | opportunities:read | `opportunity_id, member_id` |
| `network.opportunity.responded.v1` | opportunities:read | see OpenAPI |
| `network.opportunity.status_changed.v1` | opportunities:read | see OpenAPI |
| `network.opportunity.stage_changed.v1` | deals:read | `opportunity_id, from, to, value_minor|null, currency|null` |
| `projects.contribution.confirmed.v1` | projects:read | `contribution_id, project_id, member_id|null, amount_minor, currency, intent_id|null, confirmed_at` |
| `verification.submitted.v1`, `verification.identity.verified.v1`, `verification.company.verified.v1`, `verification.rejected.v1` | verification:read | verification status changes |

Internal events (audit, accounting, revenue share, petition close/certificate, project expenses) are not
offered as webhooks.

### Example: handling `dues.invoice.paid.v1`

```js
app.post('/hooks/fecapme', express.raw({ type: 'application/json' }), (req, res) => {
  if (!verify(process.env.WEBHOOK_SECRET, req.get('X-FECAPME-Signature'), req.body.toString())) return res.sendStatus(400);
  const evt = JSON.parse(req.body);
  if (seen(evt.id)) return res.sendStatus(200);
  if (evt.type === 'dues.invoice.paid.v1') markPaid(evt.data.invoice_id, evt.data.amount_minor);
  res.sendStatus(204);
});
```
