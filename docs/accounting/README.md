# Accounting (double-entry ledger)

Owner: ERP agent 10. Code: `src/Domain/Accounting`, `src/Application/Accounting`,
`src/Infrastructure/Listeners/Accounting`, `src/Interfaces/Http/{Accounting,Api/V1/Accounting}`,
`config/accounting.php`, migration `2026_10_08_700000_create_ledger_tables.php`.

> **Accountant sign-off required.** Every account code in `config/accounting.php` and
> `ChartCatalogue` is a proposal. FECAPME's chartered accountant must confirm them
> before go-live, especially mobile-money clearing (55xx), dues and subscription
> revenue, and the restricted project funds ("fonds dédiés").

## Charts

Both charts are seeded side by side. `ACCOUNTING_CHART=syscohada|sycebnl` picks the active one.
Posting rules name **logical accounts**. The map turns each one into a code for the active chart.

| Logical account | SYSCOHADA | SYCEBNL | Used by |
|---|---|---|---|
| bank | 5210 | 5210 | Payments from unknown providers, bank statements |
| mtn_clearing | 5521 | 5521 | MTN MoMo payments and refunds, MTN statements |
| orange_clearing | 5522 | 5522 | Orange Money payments and refunds, Orange statements |
| cash | 5710 | 5710 | Cash payments |
| payments_suspense | 4710 | 4710 | Joins the cash leg to the business leg (nets to 0) |
| member_receivables | 4111 | 4111 | Dues invoices, and plans with no payment |
| dues_revenue | 7061 | 7561 | Dues invoice issued (accrual) |
| subscription_revenue | 7062 | 7068 | Plan subscription activated |
| project_restricted_funds | 4770 | 1950 | Project contributions (restricted) |
| restricted_funds_released | 7180 | 7590 | Release of restricted funds when a project spends |
| project_expenses | 6380 | 6380 | Project expense recorded |
| suppliers | 4011 | 4011 | Project expense recorded |
| refunds | 7090 | 7090 | Payment refunded |
| bank_fees | 6310 | 6310 | (manual / future settlement fees) |
| opening_equity | 1010 | 1020 | Opening balances (manual) |
| result | 1300 | 1300 | Year result |

## Automatic posting

`PostLedgerEntryFromEvent` listens for `OutboxEventPublished` on the `outbox` queue. It reads only
the event payload (contracts section 4).

Each event is posted at most once, enforced in two ways:

- by event uuid, through `processed_events` and `ledger_entries.event_id` (unique);
- by business source, through the unique `(source_type, source_id)` key.

If an event is dated inside a closed period, it is booked on today's date and the description
records the original date.

| Event | Entry (journal) |
|---|---|
| payments.payment.succeeded.v1 | Dr provider clearing / Cr payments_suspense (MTN, OM or BQ) |
| payments.payment.refunded.v1 | Dr refunds / Cr provider clearing (amount = `refunded_amount_minor`) |
| dues.invoice.issued.v1 | Dr member_receivables / Cr dues_revenue (VT), plus an invoice FAC-YYYY-NNNNNN |
| dues.invoice.paid.v1 | Dr payments_suspense / Cr member_receivables (OD), plus a receipt REC-YYYY-NNNNNN |
| plans.subscription.activated.v1 | Dr payments_suspense (Dr member_receivables when there is no intent) / Cr subscription_revenue, plus a receipt |
| projects.contribution.confirmed.v1 | Dr payments_suspense / Cr project_restricted_funds [project], plus a receipt |
| projects.expense.recorded.v1 | Dr project_expenses / Cr suppliers; Dr project_restricted_funds / Cr restricted_funds_released [project] |

Every posting emits `accounting.entry.posted.v1`: `entry_id, journal, total_minor, currency, source_type, source_id`.

Other events emitted:

- `accounting.period.closed.v1`: `period_id, year, month`
- `accounting.audit.recorded.v1`: `action, subject_type, subject_id`

## Invariants

- **Balance.** Debits equal credits, there are at least 2 lines, and each line is one-sided and greater than 0.
  - The domain enforces this in `EntryDraft` and `EntryLine`.
  - On PostgreSQL, a CHECK constraint and a deferred constraint trigger (`ledger_lines_balanced`) enforce it again.
- **Immutability.** There are no drafts: an entry is posted when it is written.
  - On PostgreSQL, triggers reject UPDATE and DELETE on `ledger_entries` and `ledger_lines`.
  - Corrections are made only by reversal, and an entry can be reversed only once.
- **Periods.** A posting locks the month row with `lockForUpdate`, and so does closing a month. A closed month or year rejects postings with a 409.
- **Numbering.** Entries are numbered `<JOURNAL>-<YEAR>-<NNNNNN>`, and invoices and receipts `FAC-…` / `REC-…`. The counters are gap-free because the `ledger_sequences` row is locked FOR UPDATE inside the posting transaction.

## Reconciliation

Statement CSV format: a header row `date,reference,description,amount[,currency]`.

- `amount` is signed, in minor units (positive means money in).
- Sources are `bank`, `mtn` and `orange`.
- Re-importing the same `(source, reference)` is skipped.

Auto-matching looks for an unreconciled ledger line on the source's clearing account, with the same amount on the
matching side. It matches by reference first (the provider transaction id), then by amount within
±`ACCOUNTING_MATCH_WINDOW_DAYS`. Manual matching is available on the page and through the API.

## Export for the external accountant (Sage)

`GET /admin/finance/exports/sage?from=&to=` or `GET /api/v1/accounting/exports/sage?from=&to=`.

The file is UTF-8 with a BOM and `;` separators, one row per ledger line:

| # | Column | Sage 100 field | Format |
|---|---|---|---|
| 1 | Code journal | Code journal | ≤ 10 chars (VT, CA, BQ, MTN, OM, OD) |
| 2 | Date | Date | JJMMAA |
| 3 | N° pièce | N° pièce | e.g. OD-2026-000001 |
| 4 | N° compte général | N° compte général | active chart code |
| 5 | Libellé écriture | Libellé | ≤ 69 chars |
| 6 | Débit | Montant débit | currency units, decimal comma (XAF: integer) |
| 7 | Crédit | Montant crédit | idem |
| 8 | Référence | Référence | ≤ 17 chars (provider transaction id) |
| 9 | Section analytique | Section analytique | `PRJ<project_id>` or empty |
| 10 | Devise | Devise | ISO 4217 |

To import into Sage 100 Comptabilité:

1. Go to *Fichier → Format import/export paramétrable*.
2. Create a "Délimité" format with separator `;`, one header line to skip, and the fields above in order.
3. Import with *Fichier → Importer → Format paramétrable*.

Sage journal codes must exist (create MTN and OM once), and the journal codes must match the chart codes used in Sage. Cells that begin with `= + - @` are neutralised so the file cannot carry formula injection.

## Access

- **Pages.** `/admin/finance/*` requires `auth`, `admin`, `two-factor.admin` and `can:finance`.
- **API.** `/api/v1/accounting/*` requires `throttle:api-tier` and `accounting.key:<scope>`. The key must carry `accounting:read` or `accounting:write`, and its owner must pass the `finance` gate.
  - `accounting.key` stands in for `api.key` + `api.scope`, because `api.key` rejects anyone who is not an approved member. Staff calls are not metered by `api.meter`, because member quotas don't apply to staff.
  - Accounting keys belong to staff, not members. Their scopes are registered under `api.staff_scopes`, not in the member catalogue `api.scopes` or `api.tier_scopes`, so the top member tier never receives them and no member webhook is offered. Issue staff keys out of band (e.g. tinker `createToken`).
- **The `finance` gate.** An admin with `users.is_finance = true` passes, and so does any admin while that column doesn't exist. Defined only if `Gate::has('finance')` is false.
- **Audit.** Every admin mutation writes a `ledger_audit` row and `accounting.audit.recorded.v1`, on top of the bus `audit_logs`.

PDF for invoices and receipts: `/admin/finance/documents/{id}?format=pdf` works when dompdf is installed. Otherwise the page shows printable HTML.
