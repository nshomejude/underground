# FECAPME ERP: operator guide (Opesware Technologies)

Opesware operates the platform and receives a share of selected FECAPME revenue. Operator users have a
**read-only** view of their share; they cannot change rules or record settlements.

## Access

1. FECAPME finance links your user account to the `opesware` beneficiary.
2. Sign in and open **Revenue share** at `/operator/revenue-share`.
3. API: an API key of your operator user can read `/api/v1/revenue-share/*` (your beneficiary only); see
   [docs/api/revenue-share.md](../api/revenue-share.md).

## Your share

| Payment purpose | Opesware | FECAPME |
|---|---|---|
| Registration fee | 72% | 28% |
| Membership fee (dues) and plan subscriptions | 72% | 28% |
| Certificate and card printing | 100% | 0% |
| Project contributions, donations | 0% | 100% |

Shares are computed on the gross amount of each **successful** payment, by channel (MTN, Orange,
manual). A refund produces a negative allocation that reduces the amount due. Rule changes are versioned
with an effective date and never recompute past allocations.

## Dashboard (`/operator/revenue-share`)

- Totals for the period: gross collected, your share, settled, balance due.
- Breakdown by purpose and by channel.

[screenshot: /operator/revenue-share dashboard]

## Statement (`/operator/revenue-share/statement`)

Choose a period: opening balance, allocations, reversals, settlements received, closing balance.
Each settlement shows method (bank, MTN, Orange, cash) and reference; download the **proof** attached by
FECAPME finance.

## Disputes

Compare the statement with the allocations export provided by FECAPME finance; each allocation carries
the payment intent id so both sides can trace it to the provider transaction.
