# ERP build contracts (binding for all ERP agents)

Base branch: `hardening-scale-postgres`. Every ERP agent branches from it and follows this file. If this file and a plan disagree, this file wins.

Membership tiers (client decision, 2026-10): `micro-small-enterprise`, `startup` (rank 1),
`standard-company`, `cooperative-association` (rank 2), `institutional-partner`, `honorary-special`
(rank 3, admin-assigned only). Code must reason about ranks (`network.tier_ranks`), never about
individual slugs; a `tier` field in an event payload carries one of these slugs.

## 1. Architecture rules (API-first, API as a product)

- **API first.** Every capability ships a versioned `/api/v1` endpoint before, or together with, its web page. The web controllers call the same command/query handlers as the API. No business logic in controllers.
- **CQRS.** Writes are command DTOs (`final readonly class`) dispatched on the command bus. The bus wraps every write in `TransactionMiddleware` and `IdempotencyMiddleware`. Reads are query handlers.
- **Domain events.** Each event is recorded through `Shared\Outbox\Outbox` in the same transaction, implements `Shared\Events\DomainEvent`, and has a versioned type `<context>.<aggregate>.<verb>.v1`. Copy `src/Domain/Network/Events/ConnectionWithdrawn.php`.
- **Cross-context reactions.** Contexts react to each other ONLY by listening to `Shared\Events\OutboxEventPublished`, filtering on `$event->type()`. Register listeners in your own service provider. Listeners are queued on the `outbox` queue and are idempotent (`Shared\Outbox\IdempotentListener`). Never call another context's repositories or models.
- **API product conventions.** These match `routes/api_network.php` and `src/Shared/Api`:
  - Authenticate with the `api.key` middleware.
  - Require a scope per route with `api.scope:<scope>`.
  - Rate-limit with `throttle:api-tier` and meter with `api.meter`.
  - Errors are RFC 7807 problem+json via `ProblemRenderer` / `RuleViolation`.
  - Lists are cursor-paginated (`Shared\Api\CursorPaginator`).
  - Read endpoints use `api.etag`.
  - Unsafe endpoints accept an `Idempotency-Key` header (the bus handles it).
  - Register every operation and schema with `Shared\Api\OpenApi\Registry` from your provider's `boot()`.
- **Scopes and webhooks.** Add your scopes and webhook event types from your provider's `boot()` by merging into config, not by editing `config/api.php`:
  ```php
  config(['api.scopes' => config('api.scopes') + ['payments:read' => 'Read your payments']]);
  config(['api.tier_scopes.1' => array_merge(config('api.tier_scopes.1', []), ['payments:read'])]);
  config(['api.webhooks.events' => config('api.webhooks.events') + ['payments.payment.succeeded.v1' => 'payments:read']]);
  ```
  Webhook payloads that belong to a member must include `member_id`, which `EventEntitlement` uses for ownership filtering.
- **Admin.** Admin pages sit under `/admin/...` with middleware `auth`, `admin` and `two-factor.admin`. Finance pages additionally require the `finance` gate. The Payments context defines that gate: an admin with `users.is_finance = true`, or any admin while that column doesn't exist yet.
- **Money.** Store integer minor units in a `bigInteger` `*_minor` column plus a `currency` char(3). The default currency is `XAF`, which has no minor unit, so 5000 XAF is stored as 5000. Never use float.
- **Database.**
  - PostgreSQL 16 is the target. Migrations must also run on sqlite, because the fast suite runs there.
  - Use portable column types; jsonb, GIN and partial indexes go only inside `if (DB::getDriverName() === 'pgsql')`.
  - Index every foreign key.
  - Use `lockForUpdate()` for state transitions.
  - Every test must pass on both `phpunit.xml` (sqlite) and `phpunit.pgsql.xml` (local PG: db `fecapme_test`, user and password `fecapme`).
- **Security.**
  - Authorize every query and command with a policy.
  - Never return another member's private data.
  - Return 404, not 403, for resources the caller can't know exist.
  - Validate all input.
  - Every admin mutation writes an audit record (an event plus a history row).

## 2. Ownership and file rules

| # | Agent | Owns (namespaces / tables) | Migration prefix |
|---|---|---|---|
| 1 | Payments core | `Domain\Payments`, `Application\Payments`, `Infrastructure\Payments` (except the adapters), payment_* tables, `/webhooks/payments/*`, `/api/v1/payments` | `2026_10_08_01*` |
| 2 | MTN + Orange adapters | `Infrastructure\Payments\{MtnMomo,OrangeMoney}\*`, `config/payments.php` keys `mtn_momo` and `orange_money` | none |
| 3 | Companies registry | `Domain\Companies`, `Application\Companies`, `Infrastructure\Companies`, companies/company_* tables | `2026_10_08_10*` |
| 4 | Dues and subscriptions | dues_* and plan_subscriptions tables; plan checkout in `Application\Plans` | `2026_10_08_20*` |
| 5 | Governance proposals | proposals in `Domain\Governance\Proposals` and related | `2026_10_08_30*` |
| 6 | Petitions and certificates | `Domain\Petitions`, the PDF certificate issuer, the `/verify/{token}` resolver chain, dompdf | `2026_10_08_35*` |
| 7 | Benefits + analytics dashboards | `Domain\Benefits`, `Application\Analytics`, `/admin/analytics`, public `/transparency` | `2026_10_08_40*` |
| 8 | B2B opportunities and match analytics | `Domain\Network\Opportunities`, plus the matchmaking analytics | `2026_10_08_50*` |
| 9 | Projects transparency | `Domain\Projects` (funding, beneficiaries, KPIs, updates, contributions) | `2026_10_08_60*` |
| 10 | Accounting ledger and finance reports | `Domain\Accounting`, `Application\Accounting`, ledger_* tables | `2026_10_08_70*` |

- **Shared files.** Each agent creates its own service provider and adds exactly ONE line for it to `bootstrap/providers.php`, under the "ERP context providers" comment. It also creates its own route files and loads them from its provider (`loadRoutesFrom`): web routes in the `web` middleware group, API routes under prefix `api/v1`, name `api.v1.`, middleware `api`.
- **Do not edit:** `routes/web.php`, `routes/api.php`, `config/api.php`, `OutboxSubscriber.php` or the admin nav partial.
  - Add a nav entry by pushing to `config('admin.nav')` from your provider. If that key doesn't exist, add the link to your own pages and list it in your report.
  - Only agent 6 may edit `composer.json` / `composer.lock`, to add dompdf.
- The contracts under `src/Domain/Payments/Gateway`, `src/Application/Payments/Commands/InitiatePayment.php`, `src/Domain/Shared/Contracts` and `src/Shared/Verification` are frozen. Do not change their signatures; report it if you need a change.

## 3. Frozen contracts (already on the base branch)

- `Domain\Payments\Gateway\PaymentGateway` and its DTOs: `PaymentRequest`, `InitiationResult`, `ProviderStatus`, `ProviderNotification`, `InvalidNotification`.
- `Application\Payments\Commands\InitiatePayment`. Its handler returns the intent ULID string. The Payments core agent implements the handler.
  - **Until it is merged,** consumer agents (4 and 9) test against a fake handler registered in the test only (bind a closure handler on the bus).
  - **Payment status page.** After dispatching, consumers redirect the payer to `route('payments.status', $intentId)`. That route is owned by agent 1; in consumer tests assert the redirect URL path `/payments/{id}`.
- `Domain\Shared\Contracts\CompanyStanding`. The default is "approved member"; agent 4 binds the dues-aware implementation.
- `Domain\Shared\Contracts\CurrentCompany`. The default is null; agent 3 binds the real implementation.
- `Shared\Verification\VerifiableResolver` (tag `verify.resolvers`) and `VerifiedDocument`.
  - Agent 6 refactors `/verify/{token}` to ask the tagged resolvers in turn, wrapping the existing membership certificate as the first resolver.
  - Agent 7 adds a voucher resolver.
  - Agent 6 adds the petition resolver.

## 4. Event contracts (type → payload; all ids are strings unless noted, amounts are int minor units)

**Payments (agent 1 emits):**
- `payments.payment.initiated.v1`: `intent_id, purpose, payable_type, payable_id, member_id (int|null), amount_minor (int), currency, channel, provider`
- `payments.payment.succeeded.v1`: the same fields, plus `provider_transaction_id, succeeded_at (ISO-8601)`
- `payments.payment.failed.v1`: the same fields as initiated, plus `reason`
- `payments.payment.refunded.v1`: the same fields as succeeded, plus `refunded_amount_minor (int), refunded_at`

**Dues and subscriptions (agent 4):**
- `dues.invoice.issued.v1`: `invoice_id, member_id (int), company_id (int|null), year (int), amount_minor (int), currency, due_date`
- `dues.invoice.paid.v1`: `invoice_id, member_id, company_id, amount_minor, currency, intent_id, paid_at`
- `plans.subscription.activated.v1`: `subscription_id, member_id, plan_id (int), period_start, period_end, amount_minor, currency, intent_id|null`

**Projects (agent 9):**
- `projects.contribution.confirmed.v1`: `contribution_id, project_id (int), member_id (int|null), amount_minor, currency, intent_id, confirmed_at`
- `projects.expense.recorded.v1`: `expense_id, project_id, amount_minor, currency, category, recorded_by (int), recorded_at`
- Additional (agent 9, additive): `projects.project.status_changed.v1`: `project_id (int), from, to, actor_id (int|null)`; `projects.project.funding_goal_reached.v1`: `project_id (int), goal_minor, raised_minor, currency`; `projects.project.funding_changed.v1`, `projects.update.published.v1`, `projects.kpi.reading_recorded.v1`, `projects.beneficiaries.recorded.v1` (audit events, payload includes `project_id`).
- Contribution confirmation is emitted for online payments and for finance-recorded `manual`/`grant` contributions (`intent_id` is null for the latter). Expenses above `PROJECTS_EXPENSE_SECOND_APPROVAL_MINOR` emit `expense.recorded` only once a second finance admin approves them.

**Companies (agent 3):**
- `companies.company.registered.v1`: `company_id (int), member_id (int), name, sector_slugs (list), region`
- `companies.company.updated.v1`: `company_id, member_id`

**Governance and petitions (agents 5, 6):**
- `governance.proposal.submitted.v1`: `proposal_id, member_id`
- `governance.proposal.promoted.v1`: `proposal_id, motion_id` (plus additive `member_id`, the author, for webhook ownership)
- Additional proposal events (agent 5; `member_id` is the proposal author unless noted):
  - `governance.proposal.supported.v1`: `proposal_id, member_id, supporter_id (int), supporters_count (int)`
  - `governance.proposal.review_requested.v1`: `proposal_id, member_id, supporters_count (int)` (support threshold reached)
  - `governance.proposal.reviewed.v1`: `proposal_id, member_id, decision (start_review|needs_changes|reject|accept), status, reviewer_id (int), reason|null`
  - `governance.proposal.comment_hidden.v1`: `proposal_id, comment_id, member_id (comment author), moderator_id (int), reason`
  - API scopes `proposals:read`, `proposals:write` (tier 1). Webhooks: submitted, reviewed, promoted (scope `proposals:read`).
- `petitions.petition.opened.v1`: `petition_id, member_id`
- `petitions.petition.signed.v1`: `petition_id, member_id`
- `petitions.petition.closed.v1`: `petition_id, signatures (int), outcome`
- `petitions.certificate.issued.v1`: `certificate_id, petition_id, verify_token`

**Benefits (agent 7):**
- `benefits.voucher.redeemed.v1`: `voucher_id, benefit_id, member_id (int)` (+ additive `partner_id, redeemed_by (int)`)
- `benefits.voucher.claimed.v1`: `voucher_id, benefit_id, member_id (int), partner_id`
- Admin audit: `benefits.benefit.{created|updated|status_changed}.v1`, `benefits.partner.{created|updated}.v1`: `<subject>_id, action, changes`
- Scopes: `benefits:read|write|redeem` (tier 1+; redeem is further limited to the benefit partner's operator account or staff), `analytics:read` (tier 3).

**Analytics (agent 7)** consumes the payments, dues, plans, projects, companies, benefits, opportunity, proposal and petition events above into `analytics_daily_events` (mapping in `config/analytics.php`); amounts are aggregated in `analytics.currency` (XAF).

**Network (agent 8):**
- `network.opportunity.created.v1`: `opportunity_id, member_id`
- `network.opportunity.stage_changed.v1`: `opportunity_id, from, to, value_minor (int|null), currency|null`
- `network.opportunity.responded.v1`: `opportunity_id, response_id, member_id (the opportunity owner), responder_id`
- `network.opportunity.status_changed.v1`: `opportunity_id, member_id, from, to`

**Investment and company financials (agent 11):**
- `investment.opportunity.published.v1`: `opportunity_id, company_id (int), member_id (int|null), instrument, amount_sought_minor (int), currency`
- `investment.interest.expressed.v1`: `interest_id, opportunity_id, company_id (int), member_id (int, the investor), wants_documents (bool)`
- `investment.access.granted.v1`: `interest_id, opportunity_id, company_id (int), member_id (int, the investor)`
- `companies.financials.submitted.v1`: `company_id (int), member_id (int|null, the company owner), fiscal_year (int), revenue_minor (int|null), net_profit_minor (int|null), currency, revision (int)`. Emitted again for each corrected revision; consumers keep the highest revision per company and year.
- Admin audit events (not webhooks): `investment.opportunity.moderated.v1`, `investment.investor.reviewed.v1`, `companies.financials.reviewed.v1`.

**Fees and printing (fees agent A):** fee codes `registration_fee`, `membership_fee`, `certificate_print_security_paper`, `certificate_print_framed`, `card_print`. Payment purposes: `registration` (payable_type `registration_invoice`), `dues` (membership fee, payable_type `dues_invoice`), `certificate_printing` and `card_printing` (payable_type `print_request`). Every payment description contains its fee code.
- `fees.registration.invoiced.v1`: `invoice_id, member_id (int|null), amount_minor, currency, application_reference, tier`
- `fees.registration.paid.v1`: `invoice_id, member_id, amount_minor, currency, intent_id`
- `printing.request.created.v1`: `request_id, member_id (int), document, fee_code, amount_minor, currency`
- `printing.request.paid.v1`: `request_id, member_id, fee_code, amount_minor, currency, intent_id`
- `printing.request.status_changed.v1`: `request_id, member_id, from, to, note|null`
- Audit only (not webhooks): `fees.price.updated.v1` (`fee_code, scope, from_minor, to_minor, currency, actor_id`), `fees.registration.waived.v1` (`invoice_id, member_id, reason`).

**Accounting (agent 10)** consumes: payment succeeded/refunded, dues issued/paid, plan subscription activated, project contribution confirmed and expense recorded. It emits `accounting.entry.posted.v1`: `entry_id, journal, total_minor, currency, source_type, source_id`.
  - Also emitted: `accounting.period.closed.v1` (`period_id, year, month`) and `accounting.audit.recorded.v1` (`action, subject_type, subject_id`).
  - `source_type` is the consumed event type, `manual` or `reversal`. `source_id` is the business id: `intent_id` for payments, `invoice_id`, `subscription_id`, `contribution_id` or `expense_id`.
  - API scopes: `accounting:read` and `accounting:write`. They are for finance staff only, live in `api.staff_scopes` (not `api.scopes`) and are checked by the `accounting.key` middleware.
  - Posting rules, the logical-account map (SYSCOHADA/SYCEBNL) and the Sage export layout are in `docs/accounting/README.md`.

**Revenue sharing (FECAPME / Opesware, `RevenueSharing` context)** consumes `payments.payment.succeeded.v1` and `payments.payment.refunded.v1`, keyed on `purpose` (`registration`, `dues`, `plan_subscription` → operator 72 %; `certificate_printing`, `card_printing` → operator 100 %; `project_contribution`, `donation` and unknown purposes → FECAPME 100 %, unknown flagged `unmapped`). It emits:
  - `revenue_share.allocation.recorded.v1`: `source_event_id, kind (allocation|reversal), intent_id, purpose, channel (mtn|orange|manual), gross_minor (int, negative for a refund), currency, occurred_on, unmapped (bool), member_id (int|null), shares (list of {beneficiary, amount_minor (int), percent_bp (int), rule_id|null})`
  - `revenue_share.settlement.recorded.v1`: `settlement_id, beneficiary, amount_minor (int), currency, settled_on, method (bank|mtn|orange|cash), reference`
  - `revenue_share.rule.changed.v1`: `rule_id, purpose, effective_from, shares ({beneficiary: percent_bp})`
  - Ledger: allocation Dr `operator_revenue_share` / Cr `opesware_payable` (reversal mirrored); settlement Dr `opesware_payable` / Cr `bank|mtn_clearing|orange_clearing|cash`. Source types are the two event types above.
  - API scopes `revenue_share:read` / `revenue_share:write` are staff scopes (`api.staff_scopes`), checked by the `revenue_share.key` middleware (finance gate, or an operator user for reads).

### Webhook catalogue (event type → scope)

Delivery fails closed: an event goes only to the member named by its payload `member_id`. An event without an owner reaches nobody unless its type is listed in `api.webhooks.public_events` (currently `petitions.petition.closed.v1`). Staff scopes (`api.staff_scopes`: `accounting:*`, `revenue_share:*`, `fees:write`, `projects:write`, `benefits:redeem`) are never member scopes. Staff keys need an admin with 2FA (or the scope's partner/operator gate) when the key is issued and on every request (`api.staff:<scope>`, `Shared\Api\StaffApiGuard`). `tests/Feature/ApiProduct/WebhookCatalogueContractTest.php` keeps this list and the registered catalogue identical.

- `verification.submitted.v1` → `verification:read`
- `verification.identity.verified.v1` → `verification:read`
- `verification.company.verified.v1` → `verification:read`
- `verification.rejected.v1` → `verification:read`
- `payments.payment.initiated.v1` → `payments:read`
- `payments.payment.succeeded.v1` → `payments:read`
- `payments.payment.failed.v1` → `payments:read`
- `payments.payment.refunded.v1` → `payments:read`
- `companies.company.registered.v1` → `companies:read`
- `companies.company.updated.v1` → `companies:read`
- `investment.opportunity.published.v1` → `investment:read`
- `investment.interest.expressed.v1` → `investment:read`
- `investment.access.granted.v1` → `investment:read`
- `companies.financials.submitted.v1` → `financials:read`
- `dues.invoice.issued.v1` → `dues:read`
- `dues.invoice.paid.v1` → `dues:read`
- `plans.subscription.activated.v1` → `subscriptions:read`
- `governance.proposal.submitted.v1` → `proposals:read`
- `governance.proposal.reviewed.v1` → `proposals:read`
- `governance.proposal.promoted.v1` → `proposals:read`
- `petitions.petition.opened.v1` → `petitions:read`
- `petitions.petition.signed.v1` → `petitions:read`
- `petitions.petition.closed.v1` → `petitions:read`
- `petitions.certificate.issued.v1` → `petitions:read`
- `benefits.voucher.claimed.v1` → `benefits:read`
- `benefits.voucher.redeemed.v1` → `benefits:read`
- `network.opportunity.created.v1` → `opportunities:read`
- `network.opportunity.responded.v1` → `opportunities:read`
- `network.opportunity.status_changed.v1` → `opportunities:read`
- `network.opportunity.stage_changed.v1` → `deals:read`
- `projects.contribution.confirmed.v1` → `projects:read`
- `fees.registration.invoiced.v1` → `fees:read`
- `fees.registration.paid.v1` → `fees:read`
- `printing.request.created.v1` → `printing:read`
- `printing.request.paid.v1` → `printing:read`
- `printing.request.status_changed.v1` → `printing:read`

## 5. Definition of done (production-ready)

- [ ] Domain rules unit-tested.
- [ ] Every command and query feature-tested, with authorization tests.
- [ ] API endpoints tested for scope, ownership and problem+json errors.
- [ ] Green on sqlite AND PostgreSQL. `pint --test` clean.
- [ ] Every API operation registered in OpenAPI.
- [ ] Admin and member web pages work (Blade, match the existing layout components).
- [ ] Migrations reversible; FK indexes present.
- [ ] No secrets in code; config is read from env with `.env.example` entries.
- [ ] Commits are small, one per task, each ending with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Never push.

## 6. Shared certificate issuer and verify chain (agent 6, reusable)

- `Shared\Certificates\CertificateIssuer` (singleton):
  - `newToken(): string` (32 alphanumeric chars) and `static looksLikeToken(string): bool`.
  - `contentHash(array $canonical): string` - SHA-256 of canonical JSON (keys sorted recursively). Print it on the PDF and store it.
  - `issue(string $view, array $data, string $directory, ?string $token = null): IssuedCertificate` - renders the Blade view with dompdf (A4), stores it on the private disk at `certificates/{directory}/{token}.pdf` and returns `verifyToken, path, sha256` (of the PDF bytes), `signature` (HMAC-SHA256 of sha256 with `certificates.signing_key`, null when unset) and `bytes`. The view also receives `verifyUrl`, `verifyToken` and `qrSvg` (a data: URI for `<img src>`).
  - `render(...)` (bytes only), `read(path)`, `isIntact(path, sha256, ?signature)`, `sign(sha256)`, `disk()`.
  - Config `config/certificates.php`: `CERTIFICATES_DISK` (default `filesystems.documents_disk`), `CERTIFICATE_SIGNING_KEY`.
- `/verify/{token}` asks every service tagged `VerifiableResolver::TAG` in registration order (membership first). `VerifiedDocument::facts` is an ordered label => string map; keys starting with `_` are meta: `_state` (`valid|expired|revoked`), `_fingerprint`, `_through` (end of validity, labelled by state). A `Status` key renders the state badge in place.
- Petition events (in addition to section 4): `petitions.petition.submitted.v1`, `petitions.petition.rejected.v1` (`petition_id, member_id, reason`), `petitions.signature.revoked.v1` (`petition_id, member_id`), `petitions.petition.delivered.v1` (`petition_id, delivered_at`), `petitions.certificate.revoked.v1` (`certificate_id, petition_id, reason`). `petitions.certificate.issued.v1` also carries `kind` (`petition_record|signatory`).
