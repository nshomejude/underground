# FECAPME ERP security audit (October 2026)

- **Scope:** `hardening-scale-postgres` with every ERP branch merged: erp-01 to erp-11, fees-a-catalogue and fees-b-revenue-split. The octopus merge was clean because all of them are already contained in the base, so the line numbers below refer to that tree. The uncommitted partner-redeem files in the main checkout were also reviewed.
- **Method:** a read-only code review checked against `docs/contracts/erp-contracts.md`. Every finding below was confirmed by reading the code. Nothing was executed against a running instance.

**Severity summary:** Critical 0 · High 2 · Medium 5 · Low 9

## Status

| # | Severity | Status | Fix |
|---|---|---|---|
| H1 | High | Fixed (verified) | `EventEntitlement` fails closed on a null `member_id`; public events are an explicit allowlist. |
| H2 | High | Fixed (verified) | `StaffApiGuard` requires admin 2FA on every staff API path; staff middlewares refuse `*` abilities. |
| M1 | Medium | Fixed (branch `security-fixes-2`) | One open intent per invoice / print request / plan checkout (repeat returns it; partial unique index on pgsql/sqlite). A success for an already-settled payable is credited with `duplicate_of`, opens a `duplicate_settlement` exception (`refund_due`), stays in `payments_suspense` and is never allocated by revenue sharing; its refund clears suspense. Dues/fees/plan settle failures open an `unapplied_payment` exception instead of a log line. |
| M2 | Medium | Fixed | Per-number prompt limits in `InitiatePayment` (3 / 10 min, 10 / day, all payers and purposes), guest contributions limited per IP (5 / hour) and capped at `projects.guest_max_contribution_minor` (sign in above it). |
| M3 | Medium | Fixed | Partners read a scheduled snapshot (`investment:snapshot-growth`), never live data; dominance rule (`investment.growth.dominance_pct`, default 50 %) and rounding of totals/medians (`rounding_minor`, default 1 M XAF). Staff stay live and exact. |
| M4 | Medium | Fixed | Email match only for a verified account; invoices bind to `user_id` at issue (verified accounts only) or on `Verified`; fee routes require `verified`. |
| M5 | Medium | Fixed | Statements, revisions and attachments: owner/admin only. Data room: owner/admin, plus company staff per document (`investment_documents.staff_visible`, toggled by the owner/admin). |
| L1 | Low | Fixed | `financeOnly` checks the `finance` gate. |
| L2 | Low | Fixed | A missing provider amount is an `amount_mismatch`. |
| L3 | Low | Fixed | Empty MTN allowlist rejected unless `MTN_MOMO_ALLOW_EMPTY_CALLBACK_IPS=true` off-production. |
| L4 | Low | Fixed | One invalid receipt per intent and hour; pruned after `payments.invalid_receipt_retention_days` by `payments:expire`. |
| L5 | Low | Fixed | Project idempotency keys prefixed `proj:{user id or s:session id}:`. |
| L6 | Low | Fixed | Same project + payee summed over a rolling `projects.expense_split_window_days` (30) against the threshold. |
| L7 | Low | Fixed | Participation certificates are issued by POST + CSRF; GET only serves an issued PDF. |
| L8 | Low | Fixed | Redemption CSV goes through the shared `CsvCell::safe`. |
| L9 | Low | Fixed | `Shared\Csv\CsvCell` leaves valid numbers alone; the Sage export keeps minus signs. |

---

## High

### H1. Webhook fan-out fails open when `member_id` is null, so private events go to every subscriber

**Status:** Fixed (verified on `security-fixes-2`).

**Where:** `src/Infrastructure/ApiProduct/Webhooks/EventEntitlement.php:39-41` (shared code; it affects events registered by erp-01, erp-09, erp-11 and fees-a).

```php
$owner = $event->payload['member_id'] ?? null;
return $owner === null || (int) $owner === (int) $user->getKey();
```

When the owner is null, the event is delivered to every member whose key has the event's scope. Several registered webhook events can legitimately carry `member_id = null`:

- **`companies.financials.submitted.v1`** (`financials:read`, tier 1). `SubmitFinancialReportHandler.php:38-41` passes `$company->ownerId()`, which is null for companies registered by staff or without an owner. The payload contains `company_id`, `fiscal_year`, `revenue_minor` and `net_profit_minor`.
- **`payments.payment.*.v1`** (`payments:read`). Guest project contributions have `payerUserId = null` (`PaymentIntent.php:271`). The payload contains intent id, amount, purpose, payable and provider.
- **`projects.contribution.confirmed.v1`** (`projects:read`) for guest contributors.
- **`fees.registration.invoiced.v1`** (`fees:read`). It is issued before the applicant has an account, so `member_id` is null. The payload contains `application_reference`, the tier and the amount.

**Exploit:** any tier-1 member registers a webhook endpoint subscribed to `companies.financials.submitted.v1`. They then receive the exact revenue and net profit of every owner-less company, bypassing the `<5` suppression and the "individual figures are staff-only" rule (`CompanyGrowthHandler.php:33`). The same subscription also gives them other people's payments and applicants' registration invoices.

**Fix:**
1. Fail closed: `return $owner !== null && (int) $owner === (int) $user->getKey();`.
2. Add an explicit allowlist for genuinely public event types, such as `petitions.petition.opened/closed`, via a config key like `api.webhooks.public_events`.
3. Optionally emit `companies.financials.submitted.v1` only when an owner exists, or keep it out of the webhook catalogue entirely. It is analytics-internal.
4. Add a test that an event with a null `member_id` reaches no subscriber.

### H2. Staff powers are reachable through API keys without admin 2FA

**Status:** Fixed (verified on `security-fixes-2`).

**Where:**
- `routes/api_fees.php:30-37` together with `src/Application/Fees/Support/FeesGuard.php:15-23` (fees-a/b)
- `routes/api_projects.php:30-38` together with `src/Infrastructure/Projects/ProjectsAccess.php:15-41` (erp-09)
- `src/Interfaces/Http/Api/V1/Accounting/RequireFinanceScope.php:37` (erp-10)
- `src/Interfaces/Http/Api/V1/RevenueSharing/RequireRevenueShareScope.php:82` (fees-b)
- `PaymentPolicy::canView` behind `GET /api/v1/payments/{id}` (erp-01)
- `CompanyGrowthHandler.php:24` (`group_by=company`, erp-11)

The contract requires `auth + admin + two-factor.admin` on every admin surface. The web routes comply. The API equivalents check only `is_admin` or the `finance` gate on the key owner, never `hasTwoFactorEnabled()`.

`fees:write`, `printing:write`, `projects:write` and `financials:read` are tier-1 member scopes. An admin who is also an approved member can mint a key at `/account/api/keys` (`routes/api_product.php:21-26`, which has no 2FA requirement). They can then change fee prices, advance print requests, record project expenses, read every payment intent and read per-company financials.

Out-of-band accounting and revenue-share keys also skip 2FA. Their `$token->can()` check accepts Sanctum's default `['*']` ability.

**Exploit:** an attacker who phishes the password of an admin without 2FA, or who steals an admin's long-lived API key, gets finance-grade read and write access. The 2FA wall that protects `/admin` does not apply to them.

**Fix:**
1. Add a shared `StaffApiGuard`, called from FeesGuard, ProjectsAccess, PaymentPolicy (staff branch), CompanyGrowthHandler (staff branch), RequireFinanceScope and RequireRevenueShareScope. It requires `$user->hasTwoFactorEnabled()` whenever `config('auth.require_admin_two_factor')` is on.
2. Refuse `*` abilities in the two staff middlewares (`in_array($scope, $token->abilities, true)`).
3. Better still, move staff API operations onto staff-only scopes in `api.staff_scopes` instead of reusing member scopes such as `fees:write` and `projects:write`, and drop those from `tier_scopes.1`.

---

## Medium

### M1. A second successful payment for an already-paid invoice is silently swallowed (double charge, revenue share allocated)

**Status:** Fixed on `security-fixes-2` (see the Status table).

**Where:**
- `src/Application/Dues/Commands/PayDuesInvoiceHandler.php:21-45` (erp-04). `attachIntent` overwrites the intent, and new intents can be started while one is still pending.
- `src/Infrastructure/Listeners/Dues/ApplyPaymentOutcome.php:62-65`. The `RuleViolation` from `assertPayable()` is only `Log::warning`ed.
- `src/Application/Fees/Commands/MarkRegistrationInvoicePaidHandler.php:25-27` returns silently on `paid` (fees-a). `PayRegistrationInvoiceHandler.php:43` overwrites `intent_id` in the same way.

**Exploit:** a member, or a confused member on a slow network, approves two USSD prompts for the same invoice, which the 10/hour throttle allows. Both intents succeed in Payments. The ledger posts both, and revenue sharing allocates 72 % of both to the operator (`Allocator::allocate`). The invoice records only one payment. Because nothing reaches the reconciliation queue, the second payment is never refunded.

**Fix:**
1. In `Pay*InvoiceHandler`, if the invoice already has a non-terminal intent, return that intent id instead of creating a new one.
2. In the listeners, on any settle failure for a succeeded payment, open a Payments reconciliation exception (`overpayment` / `duplicate_settlement`) rather than logging.
3. Apply the same handling to print requests and plan checkouts.

### M2. Unauthenticated payment initiation lets anyone push USSD prompts to arbitrary numbers

**Status:** Fixed on `security-fixes-2` (see the Status table).

**Where:**
- `routes/projects_web.php:21-22`: a public `POST /projects/{slug}/contribute` with only `throttle:10,1` per IP (erp-09).
- `InitiatePaymentHandler` has no per-MSISDN limit.

**Exploit:** a botnet or a rotating set of IPs triggers MTN or Orange collection prompts on a victim's phone indefinitely (harassment or social engineering). Each prompt also costs provider API calls and creates intent rows.

**Fix:**
1. Add a `RateLimiter` keyed on `msisdn_hash` in `InitiatePaymentHandler`, for example 3 per 10 minutes and 10 per day across all purposes.
2. Add a CAPTCHA or require login for guest contributions.
3. Scope `Idempotency-Key` per session.

### M3. Company-growth aggregates can be differenced (k-suppression only)

**Status:** Fixed on `security-fixes-2` (see the Status table).

**Where:** `src/Application/Investment/Queries/CompanyGrowthHandler.php:38-90` (erp-11).

Approved investors can query any `year` and any grouping (sector, region, size band). Buckets of 5 or more companies are shown with exact totals and medians.

**Exploit:**
- **Over time:** poll a bucket before and after a single new submission. The `companies` count rises by 1, and the change in `revenue_total_minor` and `net_profit_total_minor` is that company's exact figure.
- **Across groupings:** combining sector and size-band buckets narrows sets further.
- **Own data:** an investor who also owns a company in the bucket can subtract their own figures.

**Fix:**
1. Compute from a snapshot rolled up periodically, not live data.
2. Apply a dominance rule (suppress when the top 1-2 companies are 80 % or more of the total).
3. Round totals, for example to 1 M XAF, and drop exact `net_profit_total_minor` for non-staff.
4. Require that a bucket has changed by at least k companies before it is republished.

### M4. Registration invoices can be claimed by email match without a verified email

**Status:** Fixed on `security-fixes-2` (see the Status table).

**Where:** `src/Application/Fees/Commands/PayRegistrationInvoiceHandler.php:49-53` and `routes/fees.php:16-19` (`auth` only, no `verified`) (fees-a).

**Exploit:** for an approved applicant who has no account yet, an attacker registers with the applicant's email, which is not yet verified. They then open `/account/registration-fee/{id}/pay`. The handler sets `user_id` to the attacker (line 43), which binds the invoice, and the later `fees.registration.paid.v1` `member_id`, to the attacker's account. It also leaks the amount and the invoice existence (404 vs. page).

**Fix:** require `email_verified_at !== null` for the email branch of `owns()`, and add the `verified` middleware to the fee payment routes.

### M5. Investor-facing views and the data room use "any company member" as the company boundary

**Status:** Fixed on `security-fixes-2` (see the Status table).

**Where:**
- `src/Application/Investment/Support/InvestmentAccess.php:102,148`
- `ListMyFinancialsHandler.php:23-24` together with `AccountFinancialsController.php:78-87` (erp-11)

Any `company_members` row, including the `staff` role, can download data-room documents and financial-statement attachments and read every revision. Management of the same resources is restricted to `canManageProfile()`.

**Exploit:** a junior staff user added to a company downloads the confidential audited statements and the data room.

**Fix:** gate the data room and financial attachments on `roleOf(...)->canManageProfile()` (owner or admin), or add a dedicated `canViewFinancials` role capability.

---

## Low

| # | Branch | Where | Issue | Fix | Status |
|---|---|---|---|---|---|
| L1 | erp-11 | `InvestmentAccess.php:162-165` | `financeOnly()` only checks admin. `ReviewFinancialReportHandler` and `AdminListFinancialsHandler` rely on the route's `can:finance`, which is not defence in depth for a future API twin. | Check `Gate::forUser($user)->allows('finance')` in `financeOnly`. | Fixed |
| L2 | erp-01 | `ConfirmPaymentHandler.php:137-138` with `MtnMomoGateway.php:135` | A null provider amount or currency counts as a match. If MTN omits `currency`, success is credited without an amount check. | Treat a null amount from MTN as `amount_mismatch` (Orange echoes the queried amount by design). | Fixed |
| L3 | erp-02 | `MtnMomoGateway.php:148-151` | An empty MTN callback IP allowlist is accepted outside production (staging is open to anyone holding the signed URL). Crediting still re-queries, so impact is limited to forcing status polls. | Require the allowlist whenever `mtn_momo.environment != sandbox`. | Fixed |
| L4 | erp-01 | `ProviderWebhookIntake.php:53` | Each invalid delivery inserts a receipt row with a random event id, so a holder of a signed URL can grow `payment_webhook_receipts` without bound (throttled to 120/min per IP). | Dedupe invalid receipts per intent and hour, or count them instead of inserting. | Fixed |
| L5 | erp-09 | `ProjectPageController.php:64`, `ProjectApiController.php:76` | A client `Idempotency-Key` is used raw (not prefixed by user or session), unlike `/api/v1/payments` (`api:{user}:`). Others' keys can be squatted, which makes their initiation fail with 409. | Prefix with `proj:{user_id or session id}:`. | Fixed |
| L6 | erp-09 | `RecordProjectExpenseHandler.php:39` | The second-approval threshold can be bypassed by splitting an expense into several entries at or below the threshold. | Sum the same project, category and payee over a rolling 30 days against the threshold, or flag splits for review. | Fixed |
| L7 | erp-06 | `PetitionController.php:111-117` | GET `/petitions/{slug}/participation-certificate` issues a certificate as a side effect, so the state change happens on GET and can be triggered cross-site. | Issue on POST and serve the PDF on GET. | Fixed |
| L8 | erp-07 | `BenefitAdminController.php:129` | The redemption CSV writes `partner` (admin-entered) without formula neutralisation. Every other export uses `safe()`. | Wrap text cells in the same `safe()` helper. | Fixed |
| L9 | erp-10 | `CsvResponse.php:52` | Formula neutralisation also prefixes legitimate negative numbers (`-500` becomes `'-500`), corrupting Sage and report imports, and it will tempt someone to disable it. | Skip the prefix when `is_numeric($cell)`, as `AdminFinancialsController::cell` does. | Fixed |

---

## Verified as sound (no finding)

- **Payment webhooks:**
  - The per-intent HMAC URL is compared with `hash_equals`.
  - The provider must match the intent.
  - The Orange `notif_token` is compared with `hash_equals`.
  - MTN uses an IP allowlist (enforced in production) plus a mandatory re-query.
  - The receipt store and confirmation commit together; the receipt is unique on `(provider, event_id)`, so a duplicate delivery is a no-op.
  - `ConfirmPayment` locks the intent, and the `Succeeded`/`Refunded` short-circuit prevents a double credit.
  - Amount mismatches and late successes go to the reconciliation queue.
  - The fake gateway is refused in production.
  - The webhook route sits outside the `web` group (no CSRF needed) and has its own throttle.
- **Payments API:** `purpose` is limited to `donation`. Downstream listeners key on `purpose`+`payable_type`, so a crafted `payable_type` cannot settle a dues or fee invoice. Payment views return 404 for foreign intents.
- **Money:** integer `*_minor` columns are used throughout. The revenue split has a residual beneficiary (allocations always sum to gross) and is unique on `(source_event_id, beneficiary_id)`. Refund caps hold. Refunds lock the intent.
- **Ledger:** append-only. On PostgreSQL there are `ledger_entries_immutable`/`ledger_lines_immutable` triggers and a deferred balance trigger. Sequences use `lockForUpdate`, and the period is locked on posting.
- **Revenue share, operator view:** aggregates and the operator's own statement and proofs only (beneficiary-scoped). No member ids reach the operator.
- **Partner redemption:** handled by `RedeemVoucherHandler` plus the `benefits.partner` gate. Unknown and foreign codes both return 404, and the voucher is locked. Codes are 31^8, with throttling. Verify tokens are 32-40 random characters.
- **Raw SQL:** every `selectRaw`/`DB::raw` interpolation is an int or a code constant. There is no `$request->all()` mass assignment, and the models with `$guarded = []` are only filled from validated arrays.
- **Templates:** the only `{!! !!}` uses are escaped `nl2br(e())` or SVGs generated by the server. dompdf runs with `enable_remote=false` and `enable_php=false`.
- **Uploads:** company, data-room and financials uploads are sniffed with `finfo` against an allowlist and stored under UUID names on a private disk. Downloads are served as attachments with `no-store`.
- **Outbound webhooks:** an SSRF guard covers private and reserved ranges (including IPv4-mapped addresses) with DNS pinning and no redirects.
- **PII:** the NIU (company tax id) is an `encrypted` cast and `$hidden`, and exports show only the last 4 digits. The MSISDN is stored masked plus an HMAC hash. `Redactor` strips phone, partyId and token fields from provider logs.
- **Routes:** every `/admin` route group carries `two-factor.admin`, and finance groups add `can:finance`. Staff API scopes stay out of `api.scopes`, so members cannot mint keys with them.
