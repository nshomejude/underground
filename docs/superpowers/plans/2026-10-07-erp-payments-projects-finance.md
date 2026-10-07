# FECAPME ERP: Payments, Analytics, Project Transparency, Accounting

Date: 2026-10-07. Status: plan (no code changed). Target DB: PostgreSQL (driver-agnostic migrations; money is `bigInteger` minor units. XAF has no minor unit, so 1 unit = 1 XAF. Store `currency` char(3) next to each amount anyway).

## 0. Answer to the client

Not yet. Today the platform is a **membership, governance and content portal with an API product**, not an ERP. It has no payment collection, no accounting, and no funded-project tracking. Admin analytics are counters only. This plan adds the four missing ERP pillars and reuses what is already there: bounded contexts under `src/`, `Shared\Bus\CommandBus`, `Shared\Outbox`, `/api/v1` with scopes, and the admin area behind `auth, admin, two-factor.admin`.

## 1. Gap analysis

| Area | Status | Evidence |
|---|---|---|
| Plan catalogue and change requests | EXISTS | `database/migrations/2026_10_03_100007_create_membership_plans_tables.php`, `src/Application/Plans/Commands/*`, `routes/plans.php` |
| Plan checkout / payment | MISSING | Plan change is a manual admin approve/decline flow (`DecidePlanChangeHandler`). No payment step. `price_cents` defaults to **USD** |
| MTN MoMo / Orange Money | MISSING | No match for momo/orange/cinetpay/campay/notchpay/flutterwave anywhere in `src/`, `app/` or `routes/` |
| Membership dues | MISSING | No dues, invoice or payment tables |
| Webhooks, idempotency infrastructure | PARTIAL | Command-bus idempotency keys (commit ca5f05c) and outbox with skip-locked claiming (`src/Shared/Outbox/Outbox.php`, `RelayOutbox`, `RetryOutboxEvent`) can be reused. There is no inbound webhook endpoint |
| Admin dashboard | PARTIAL | `app/Http/Controllers/Admin/AdminDashboardController.php` shows only application, inquiry, insight, event and user counts |
| API usage analytics | EXISTS | `api_usage` tables (`2026_10_05_000010`), `UsageMeter`, `UsageRollup`, `RollupApiUsage`, `ApiUsageController` |
| Membership growth, sector, region, governance-participation charts | MISSING | Raw data exists (membership applications, `src/Domain/Governance` VoteCast/Motion), but nothing aggregates it |
| Exports (CSV/XLSX/PDF) | MISSING | |
| Projects | PARTIAL (content only) | `2026_08_30_000016_create_projects_table.php` holds slug, icon, title, sector, body and position. It has no goal, raised amount, beneficiaries, KPIs, updates or ledger |
| Portfolio engagements | PARTIAL (content) | `2026_08_30_000015_create_portfolio_engagements_table.php` |
| Accounting / ledger / invoices / budgets | MISSING | |

## 2. Sub-project A: Payments (Mobile Money)

### 2.1 Provider research and recommendation

- **MTN MoMo Open API** (momodeveloper.mtn.com). This is the Collections product. Setup: create an API user and API key (sandbox through the provisioning endpoints, production keys through the MTN Cameroon partner portal after KYC/contract). Flow: `POST /collection/token/` (Basic auth, gives a Bearer token), then `POST /collection/v1_0/requesttopay` with an `X-Reference-Id` (UUID, which is the idempotency key), `X-Target-Environment` (`mtncameroon` in production) and `X-Callback-Url`. The payer approves on their phone with USSD/PIN. Status comes from `GET /requesttopay/{referenceId}` (PENDING/SUCCESSFUL/FAILED). The callback is **unsigned**, so it must be treated as a hint only and always re-queried. Sandbox runs only in EUR.
- **Orange Money Cameroon**. The Orange Developer "Orange Money Web Payment" (OAuth2 client credentials, `webpayment` endpoint returns a `payment_url` and `pay_token`, `notif_url` callback carrying a `notif_token`) has an uneven public offering for CM. In Cameroon, merchant access usually goes through Orange Cameroon's merchant API (OM "MP" payment push with an `X-AUTH-TOKEN`) under a bilateral contract. Onboarding is slow and paperwork-heavy.
- **Aggregators active in Cameroon:**
  - **CinetPay**: covers MTN and Orange CM plus cards and the wider CEMAC/UEMOA region. It sends an HMAC `x-token` header on notifications and has a check-transaction API. It is mature and widely used.
  - **Campay**: Cameroon-only, covers MTN and Orange. Simple REST `collect` call with a webhook signed by a JWT. Developer-friendly, with lower setup friction.
  - **NotchPay**: Cameroon-based, covers MoMo, OM and cards. Webhooks are signed with HMAC-SHA256 (`x-notch-signature`). Hosted checkout or direct charge.
  - **Flutterwave**: offers XAF mobile money, but its Cameroon MoMo coverage and merchant onboarding have been inconsistent. Cards are strong.

**Decision (client, 2026-10-07): integrate MTN MoMo and Orange Money DIRECTLY. No aggregator.** The provider-agnostic port is kept, so an aggregator can be added later as one more adapter.

**What a direct integration means:**

1. **Two contracts, two KYCs, two settlement accounts.** These are business prerequisites the client must start now, because sandbox access is not production access:
   - MTN Cameroon MoMo merchant/Collections agreement and production API user/key (`X-Target-Environment: mtncameroon`).
   - Orange Cameroon merchant agreement: the Orange Money web payment / merchant payment API, with credentials, the merchant number/channel MSISDN and a PIN.
2. **MTN callbacks are unsigned.** Never trust the callback body:
   - Treat the callback as a trigger only and always confirm with `GET /collection/v1_0/requesttopay/{referenceId}` before crediting.
   - Restrict the callback route to MTN's published source IPs (config list) as defence in depth.
   - Make the callback URL unguessable per intent: `/webhooks/payments/mtn/{intentUlid}/{hmac}`, where the hmac is computed with our own secret.
3. **Orange.** The web payment flow returns `pay_token` and `notif_token`:
   - Verify the notification by constant-time comparing the `notif_token` stored on the intent.
   - Then confirm the status through the transaction-status endpoint.
   - If Orange CM provides the merchant-payment (push) API instead, implement it as `OrangeMoneyGateway` with the same port. The exact variant is decided by the contract Orange CM signs; build behind the port and finish the adapter once credentials arrive.
4. **Token management.** Both use OAuth/Basic → bearer tokens with an expiry. Cache tokens in Redis per provider with a TTL slightly under the expiry, and refresh on a 401.
5. **Reconciliation per provider.** Import each provider's merchant statement separately, into a clearing account per provider in the ledger (one 5xx account for MTN, one for Orange).
6. **Sandbox.** The MTN sandbox (EUR only, provisioning API to create the API user) is used in CI contract tests via recorded fixtures. Orange has no reliable public CM sandbox, so use recorded fixtures plus a `FakeGateway`.
7. **Channel selection.** Pick the channel from the MSISDN prefix (Cameroon MTN vs Orange ranges, kept in config because ranges change), with user override.

**Before go-live, confirm current API versions, endpoints, fees and payout delays with MTN Cameroon and Orange Cameroon.** The details above come from published docs and have not been checked against a live contract.

### 2.2 Domain model (`src/Domain/Payments`)

- `PaymentIntent` (aggregate). Fields: id (ULID), `purpose` (enum: `dues`, `plan_subscription`, `project_contribution`, `donation`), `payable_type/payable_id`, `payer_user_id` (nullable for anonymous donors), `amount_minor`, `currency`, `channel` (`mtn_momo`, `orange_money`, `card`), `msisdn` (stored masked plus a hash), `provider`, `provider_reference`, `status` (`pending`, `processing`, `succeeded`, `failed`, `expired`, `refunded`), `idempotency_key` (unique), `expires_at`, `succeeded_at`, `failure_reason`. Allowed status transitions are enforced in the entity.
- `PaymentAttempt` records each provider call and stores the raw request/response JSON, redacted.
- `WebhookReceipt` holds provider, `event_id` (unique per provider), signature validity, payload, `processed_at`.
- `Port: PaymentGateway`:
  - `initiate(PaymentRequest): InitiationResult` returns a redirect URL or "awaiting phone approval".
  - `fetchStatus(providerRef): ProviderStatus`
  - `verifyWebhook(Request): VerifiedEvent`, which throws on a bad signature.
  - `refund(...)`, optional.
- Adapters live in `src/Infrastructure/Payments/{MtnMomo,OrangeMoney,Fake}Gateway.php`, plus `MtnMomoTokenProvider` and `OrangeMoneyTokenProvider` (Redis-cached tokens) and `MsisdnChannelResolver`. `FakeGateway` is used for tests and local work. Selection comes from `config/payments.php` (`default`, per-channel override).

### 2.3 Migrations (new, timestamped 2026_10_08_*)

`payment_intents`, `payment_attempts`, `payment_webhook_receipts`, `dues_schedules` (tier_slug, year, amount_minor, due_date), `dues_invoices` (member, year, amount_minor, status, intent_id), `plan_subscriptions` (user, plan, period_start/end, status, last_intent_id). Add an alter migration for `membership_plans` that adds `price_minor bigint` and changes the default currency to `XAF`. Backfill from `price_cents`, then deprecate `price_cents`. Use only portable column types: no enums, use string plus a check in the domain, and `json` rather than `jsonb`-specific operators.

### 2.4 Commands and queries

Commands (via the CommandBus with idempotency keys):

- `InitiatePayment`
- `HandleProviderWebhook`
- `ConfirmPayment`, which is internal: it re-queries the provider before marking success
- `ExpireStalePayments` (scheduled)
- `IssueDuesInvoices` (yearly)
- `StartPlanCheckout`. This replaces the manual approval for paid plans. A successful payment auto-approves the `PlanChangeRequest`.
- `RecordManualPayment`, for an admin recording a cash or bank transfer, with a mandatory attachment and a reason

Queries: `GetPaymentIntent`, `ListMyPayments`, `ListPayments` (admin filters), `GetReconciliationReport`.

### 2.5 Routes and pages

- Web: `/account/payments`, `/account/dues`, `/account/plans/{plan}/checkout`, `/projects/{slug}/contribute`, and a `/payments/{intent}/status` page that polls.
- Webhooks: `POST /webhooks/payments/{provider}`. Exclude it from CSRF, rate-limit it, and leave it outside the auth middleware.
- Admin (2FA): `/admin/payments`, `/admin/payments/reconciliation`, `/admin/dues`.
- API v1: `POST /api/v1/payments` (scope `payments:write`), `GET /api/v1/payments/{id}`, and `GET /api/v1/dues` (scope `payments:read`).

### 2.6 Events (outbox)

`PaymentInitiated`, `PaymentSucceeded`, `PaymentFailed`, `PaymentRefunded`, `DuesInvoiceIssued`, `DuesPaid`, `PlanSubscriptionActivated`. These events feed the ledger (D), project funding (C), notifications (Messaging) and member standing, so that governance's `MemberStandingProvider` can require paid-up dues before voting.

### 2.7 Security and reliability

- **Webhook verification.** Use the adapter's HMAC or JWT check with a constant-time compare. Reject requests outside a timestamp tolerance where the provider supplies one. **Always re-query provider status before crediting**, even when the signature is valid. Store every receipt, and treat a duplicate `event_id` as a no-op.
- **Idempotency.**
  - Use a unique `idempotency_key` on the intent, sent to the provider as the reference.
  - Lock state transitions with `lockForUpdate` inside a transaction.
  - Use `ShouldBeUnique` on the confirmation job.
- **Reconciliation.**
  - A scheduled command `payments:reconcile` re-queries every intent stuck in `pending`/`processing` for more than 10 minutes.
  - A daily import of the provider settlement report (CSV/API) is matched on provider_reference and amount. Mismatches go to a `reconciliation_exceptions` table shown in an admin queue.
- **PCI DSS** does not apply to mobile money. For cards, use hosted checkout only so that card data never touches FECAPME servers (SAQ-A).
- **Data protection.** Mask MSISDNs in the UI. Redact secrets from stored payloads. Keep provider keys in `.env` and a secrets store.
- **Audit trail.** Every status change writes an outbox event plus a `payment_status_history` row. Manual payments require an admin user, a reason and an attachment.

### 2.8 Tests

- Unit tests for state transitions.
- Contract tests per adapter with recorded fixtures.
- Webhook signature tests covering valid, tampered and replayed payloads.
- A feature test for the full checkout using `FakeGateway`.
- A concurrency test for duplicate webhooks, run on PostgreSQL in CI.
- A reconciliation test.

**Effort: about 22 tasks.**

## 3. Sub-project B: Analytics dashboards

### 3.1 What to build (`src/Application/Insights/Analytics` or a new `Analytics` context)

Read-model queries backed by **nightly rollups** (the same pattern as `UsageRollup`):

- `analytics_daily_members`: date, tier, sector, region, new, active, lapsed.
- `analytics_daily_payments`: date, purpose, channel, amount_minor, count.
- `analytics_governance`: motion, eligible voters, votes cast, turnout percent.
- Project funding, read live from C's ledger views.

KPIs and charts:

- Membership growth by month and tier.
- Dues collection rate (paid ÷ invoiced) by year and region.
- Sector breakdown.
- Regional choropleth of Cameroon's 10 regions. Use a static GeoJSON in `public/geo/cm-regions.json`, and add a `region` field to member profiles if one is not present.
- Governance participation (turnout per motion, trend).
- Project funding (goal vs raised).
- Payment channel mix (MTN vs Orange).
- The existing API usage view, linked in.

### 3.2 Pages and routes

`/admin/analytics` (tabs: Members, Dues, Governance, Projects, Payments, API). Each chart reads from `GET /admin/analytics/{metric}.json?from&to&region&sector` with server-side filters. A public subset (member count, sectors, regions, project totals) goes on `/transparency`.

### 3.3 Exports

- `ExportReport` command, queued, using `maatwebsite/excel` (or a native CSV stream). It produces CSV or XLSX, plus PDF through a Blade view and dompdf.
- The file goes to private storage with a signed, expiring download URL.
- Each export is audit-logged (who, what, filters).

### 3.4 Migrations, commands, tests

- Migrations: three rollup tables and `report_exports`.
- Commands: `analytics:rollup` (scheduled) and `ExportReport`.
- Tests: check rollup correctness against fixtures, test that filters are applied, and test that exports are authorised (admin plus 2FA only) and that signed URLs expire.
- Security: aggregated data only on public pages, and cell suppression when a region/sector bucket has fewer than 5 members, to avoid re-identification.

**Effort: about 12 tasks.**

## 4. Sub-project C: Projects with funding transparency

### 4.1 Domain (`src/Domain/Projects`, new context; keep the `projects` table as the content row)

The project row gains these fields:

- `status`: `draft`, `fundraising`, `active`, `completed`, `cancelled`
- `funding_goal_minor`
- `currency`
- `start_date`, `end_date`
- `region`
- `beneficiaries_planned`, `beneficiaries_actual`
- `is_public`

Related entities:

- `ProjectKpi`: name, unit, baseline, target, current, as_of.
- `ProjectUpdate`: title, body, media, published_at.
- `ProjectContribution`: links to a `payment_intent`, with contributor (nullable), display name or anonymous, amount_minor, and source (`online`, `manual`, `grant`).
- `ProjectExpense`: amount, category, supplier, document, approved_by. This is mirrored to the ledger.

Raised, remaining and percent-funded are **derived** from contributions with `status = confirmed`, never stored as editable numbers. A cached `raised_minor` column, updated only by the event handler, is allowed for listing speed.

### 4.2 Migrations

- An alter migration on `projects` (nullable additions, so the current content keeps working).
- New tables: `project_kpis`, `project_kpi_readings` (history), `project_updates`, `project_contributions`, `project_expenses`, `project_beneficiary_reports`.

### 4.3 Commands, queries, events

- Commands: `CreateProject`, `UpdateProjectFunding`, `PublishProjectUpdate`, `RecordKpiReading`, `RecordBeneficiaries`, `RecordProjectExpense`, `CloseProject`.
- Listener: on `PaymentSucceeded` with purpose `project_contribution`, call `ConfirmContribution`.
- Queries: `ListPublicProjects`, `GetProjectTransparency` (goal, raised, remaining, spent, balance, KPIs, beneficiaries planned vs actual, updates, ledger), `ListContributions`.
- Events: `ProjectContributionConfirmed`, `ProjectExpenseRecorded`, `ProjectFundingGoalReached`, `ProjectUpdatePublished`.

### 4.4 Routes and pages

- Public: `/projects`, `/projects/{slug}` (progress bar, KPI cards, beneficiaries chart, updates timeline, contribute button) and `/projects/{slug}/ledger`. The ledger shows contributions (names only if the contributor opted in), expenses with category and document reference, and CSV download.
- Admin: `/admin/projects/*` CRUD plus KPI, update and expense forms.
- API: `GET /api/v1/projects`, `GET /api/v1/projects/{slug}/transparency` (scope `projects:read`, ETag).

### 4.5 Security and tests

- Expenses need admin plus 2FA, and above a configurable threshold a **second approver** (maker-checker).
- Contributions are immutable. Corrections are made by reversing entries.
- Contributor PII is hidden by default.
- Tests:
  - Derived totals match the sum of confirmed contributions.
  - A duplicate payment event does not double-count.
  - A private project returns 404.
  - KPI history is preserved.

**Effort: about 16 tasks.**

## 5. Sub-project D: Accounting (double-entry ledger)

### 5.1 Build in or integrate

The recommendation is to **build a minimal in-app ledger** (sub-ledger and management accounts) and **export to the accountant's statutory tool**. Cameroonian firms commonly run Sage SAARI/Sage 100 or Odoo with the OHADA localisation. Reasons:

- Payments, dues and projects need real-time automatic postings and public transparency, which an external tool cannot drive.
- The statutory SYSCOHADA financial statements (DSF filing) remain the chartered accountant's job.
- A full ERP integration (for example Odoo through JSON-RPC) can be added later as an adapter on the same export port.

### 5.2 Chart of accounts (SYSCOHADA revised, seeded subset)

The chart is seeded as a starting point and is editable by admins. It should be validated by FECAPME's accountant.

| Code | Account |
|---|---|
| 521 | Banques |
| 571 | Caisse |
| 585 | Virements de fonds |
| 5xx | Mobile-money clearing account per provider: one for MTN MoMo, one for Orange Money; confirm the codes with the accountant |
| 411 | Membres (cotisations à recevoir) |
| 4191 | Avances reçues |
| 401 | Fournisseurs |
| 4471 | Impôts (TVA as applicable) |
| 706 | Cotisations / abonnements |
| 7xx | Subventions / dons; for associations, consult the SYCEBNL framework (OHADA non-profit accounting standard), which may apply to FECAPME as a federation |
| 6xx | Charges |
| 631 | Frais bancaires / commissions mobile money |
| Projects | Track by an analytic `project_id` dimension on each line rather than separate accounts |

### 5.3 Model and migrations

- `ledger_accounts`: code, name, class 1 to 9, type, parent, is_active.
- `fiscal_periods`: year, month, status open/closed.
- `journals`: VT sales, BQ bank, MM mobile money, OD misc.
- `journal_entries`: number (sequential per journal and year, gap-free, using a counter row locked FOR UPDATE), date, period, description, source_type/source_id unique (**idempotent posting**), posted_by, reversal_of.
- `journal_lines`: entry, account, debit_minor, credit_minor, project_id nullable, member_id nullable.
- `invoices`, `invoice_lines`, `receipts` (numbered and PDF), `budgets` and `budget_lines` (account or project, period, amount).

Invariants:

- Each entry balances (sum of debits = sum of credits), checked in the domain and again by a deferred check or test.
- Posted entries are **immutable**. Corrections are made only by reversal.
- No posting into a closed period.

### 5.4 Automatic posting rules (outbox listeners, `src/Application/Accounting/Posting`)

| Event | Entry |
|---|---|
| `DuesInvoiceIssued` | Dr 411 / Cr 706 |
| `PaymentSucceeded` (dues) | Dr 5211 clearing / Cr 411. Then issue a receipt |
| `PaymentSucceeded` (plan) | Dr 5211 / Cr 706, or Cr 4191 for deferred revenue if the period spans years |
| `ProjectContributionConfirmed` | Dr 5211 / Cr 7xx subsidies, analytic project tag |
| Provider fee (from settlement) | Dr 631 / Cr 5211 |
| Settlement payout | Dr 521 / Cr 5211 |
| `ProjectExpenseRecorded` | Dr 6xx (project tag) / Cr 401, then Dr 401 / Cr 521 on payment |

### 5.5 Reports and exports

- Trial balance, general ledger per account, income statement (classes 6 and 7), cash position (classes 5x by day), budget vs actual (by account and project), and member statement.
- Exports: CSV/XLSX, a FEC-style flat journal export, and PDF.
- A `LedgerExporter` port ships with CSV first; Sage and Odoo adapters come later.

### 5.6 Routes, security, tests

- Routes: `/admin/finance/{accounts,journal,entries/{id},invoices,receipts,budgets,reports/*,periods}`, all admin plus 2FA. Add a new `finance` permission so that the treasurer and accountant roles are separate from content admins.
- Every manual entry and period close is audited.
- Tests:
  - Property test that every posted entry balances.
  - Replaying the same event posts once.
  - A closed period rejects postings.
  - Trial balance totals are equal.
  - Reversal nets to zero.
  - Sequence numbers are gap-free under concurrency (PostgreSQL).

**Effort: about 20 tasks.**

## 6. Cross-cutting

- **Money value object**: `Shared\ValueObjects\Money` (int minor, currency), with XAF formatting `1 250 000 FCFA`. No floats anywhere.
- **Roles**: add `treasurer` and `accountant` capabilities.
- **Notifications** (Messaging): payment receipts and dues reminders by SMS/email.
- **Migrations**: no MySQL-specific types, `bigInteger` for money, `json` columns, explicit indexes on `(status, created_at)`, unique `(provider, provider_reference)`.

## 7. Work packages

| WP | Scope | Tasks | Depends on | Shared and conflicting files |
|---|---|---|---|---|
| WP0 Foundations | Money VO, `config/payments.php`, roles/permissions `finance`, `region` on member profile, API scopes `payments:*`, `projects:read` | 5 | none | `config/`, `app/Providers/*ServiceProvider.php` (bus/handler registration), `AuthServiceProvider`/gates, API scope list |
| WP1 Payments core | Port, intents, FakeGateway, webhook endpoint, receipts, idempotency, status page, reconcile command | 10 | WP0 | `routes/web.php` (require a new `routes/payments.php`), `bootstrap/app.php` (CSRF except), `routes/console.php`/scheduler |
| WP2a MTN MoMo adapter | Direct Collections API: token provider, requesttopay, status query, per-intent signed callback URL, IP allowlist, sandbox fixtures, contract tests | 5 | WP1 port frozen | `config/payments.php` only |
| WP2b Orange Money adapter | Direct Orange CM API: token provider, web payment / merchant payment, notif_token verification, status query, fixtures, contract tests | 5 | WP1 port frozen | `config/payments.php` only |
| WP3 Dues and plan checkout | Dues schedules/invoices, `StartPlanCheckout`, auto-approve plan request, XAF price migration | 7 | WP1 | `src/Application/Plans/*`, `routes/plans.php`, `membership_plans` alter migration. **Conflicts with any active Plans-workstream branch** |
| WP4 Projects transparency | Projects context, migrations, admin CRUD, public pages, API, contribution listener | 16 | WP0; contribution flow needs WP1 | `projects` table alter, existing Projects/Content views and seeders, `routes/api_*.php` |
| WP5 Ledger | CoA seed, journals, entries, posting listeners, invoices/receipts, periods | 12 | WP1 events (and WP3 and WP4 event names, so freeze event contracts early) | `OutboxSubscriber` registration, event classes |
| WP6 Finance reports and budgets | TB, P&L, cash, budget vs actual, exports, LedgerExporter | 8 | WP5 | `ExportReport` infrastructure shared with WP7 |
| WP7 Analytics and exports | Rollups, `/admin/analytics`, regional map, public `/transparency`, export pipeline | 12 | WP0; project/payment metrics need WP1 and WP4 | `AdminDashboardController` and admin nav layout, scheduler |
| WP8 Hardening | PostgreSQL concurrency tests, security review of webhooks, reconciliation exceptions UI, runbook | 5 | all | CI config |

**Parallelisation:**

1. Run WP0 first and keep it small.
2. Then run WP1, WP4 (non-payment parts) and WP7 (membership and governance metrics) in parallel.
3. Then run WP2a and WP2b (in parallel), WP3 and WP5.
4. Then WP6, and finally WP8.

Freeze the event payload contracts (`PaymentSucceeded`, `ProjectContributionConfirmed`, `DuesInvoiceIssued`, `ProjectExpenseRecorded`) at the end of WP1 so that WP4 and WP5 can build against them.

Files most likely to conflict, which each package should touch in a single owned commit:

- service-provider handler maps
- `routes/web.php` requires
- the admin navigation Blade partial
- the scheduler
- `OutboxSubscriber`

Total: about 80 tasks in 9 work packages.
