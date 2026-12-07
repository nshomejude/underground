# FECAPME Platform: Architecture and Database Schema

| | |
|---|---|
| **Prepared by** | Mr Nshome |
| **Contact** | nshome@opesware.com |
| **Location** | Douala, Cameroon |
| **Date** | 28 October 2026 |
| **Audience** | Incoming / reviewing developer |
| **Codebase** | `fecapme/network` (Laravel 13, PHP 8.3) |

> Confidential. Prepared for the named recipient only. This document describes structure, not secrets: no credentials, keys or production data are included.

---

## 1. Summary

FECAPME is a **modular monolith**: one deployable codebase, divided internally into bounded contexts, run as several cooperating processes from a single container image. It is **API-first**: the versioned JSON API is the product, and the server-rendered website is one of its clients. Internally it follows **Domain-Driven Design** with **hexagonal (ports and adapters) layering**, **CQRS** through an in-process command/query bus, and **event-driven integration through a transactional outbox**.

| Concern | Choice |
|---|---|
| Language / framework | PHP 8.3, Laravel 13 |
| Architectural style | Modular monolith, DDD, hexagonal layers, CQRS, transactional outbox |
| API | REST/JSON, `/api/v1`, OpenAPI-described, API-key + Sanctum auth, scopes, tiered rate limits and quotas, webhooks |
| Database | PostgreSQL 16 (citext, jsonb, pg_trgm) behind PgBouncer; optional read replicas |
| Cache / sessions / queues | Redis (phpredis), Laravel Horizon |
| Realtime | Laravel Reverb (websockets), Laravel Echo on the client |
| Front end | Server-rendered Blade, Tailwind CSS 4, Vite 8, d3-geo globe; English and French |
| Files | Local disk or S3-compatible storage (Flysystem) |
| Payments | MTN Mobile Money and Orange Money gateways, webhook receipts, reconciliation |
| PDFs / codes | dompdf (certificates, brochures), QR and Code128 generators |
| Delivery | Docker Compose, GitHub Actions (lint, static analysis, tests on SQLite and PostgreSQL, migration round-trip) |

---

## 2. Layered structure

Business code lives under `src/` in four layers plus a shared kernel. The `app/` directory is the Laravel skeleton (older web controllers, models, notifications, view pieces). The **intended** rule is that dependencies point inward only; the code follows it fully at the Domain boundary and only partly in the Application layer (see the note after the table).

```
Interfaces  ─▶  Infrastructure  ─▶  Application  ─▶  Domain
 (HTTP edge)     (Eloquent, gateways,  (use cases:       (pure PHP:
                  listeners, mail)      commands/queries)  entities, rules)
                         Shared kernel (buses, outbox, API plumbing, Money)
```

| Layer | Namespace / path | Responsibility |
|---|---|---|
| Domain | `Domain\` · `src/Domain` | Entities, aggregate roots with status machines, value objects, domain events, policies, domain services, repository and port contracts. Framework-light by design: no imports from `Application`, `Infrastructure` or `Interfaces`. Two small exceptions: 19 files use Laravel's `Str` and `Carbon` helpers, and one repository contract (`Verification/Repositories/SubmissionRepository`) references two Eloquent models in `App\Models`. |
| Application | `Application\` · `src/Application` | Use cases: commands, queries, actions, DTOs, view models. Built on the Domain, but pragmatic about Laravel (see note below). |
| Infrastructure | `Infrastructure\` · `src/Infrastructure` | Eloquent models and repository implementations, per-context service providers, event listeners, notifications, payment gateways, console commands, realtime and API metering. |
| Interfaces | `Interfaces\` · `src/Interfaces` | HTTP controllers (`Http/Api/V1`, `Http/Web`), form requests, middleware. |
| Shared kernel | `Shared\` · `src/Shared` | Command/query buses and their middleware, outbox, idempotency, API-key auth, scopes, problem-details errors, cursor pagination, OpenAPI registry, `Money` value object, CSV and certificate helpers. |

**How strictly the layering is followed (measured on the current code).** The Domain layer (243 files) imports nothing from `Application`, `Infrastructure` or `Interfaces`; 19 of its files use Laravel's `Str` or `Carbon` helpers and one references `App\Models`. The Application layer (691 files) is looser than the README suggests: 164 files import classes directly from `Infrastructure\` (many of them Eloquent models), 94 import from `App\`, and 145 use Laravel classes such as the `DB` facade. In practice many command and query handlers talk to Eloquent directly instead of going through repository interfaces. A developer should treat the four-layer rule as the direction of travel, not as an enforced boundary (no dependency-checking tool such as Deptrac is configured).

### Bounded contexts

Content · Insights · Engagement (confidential inquiries) · Membership (tiers, applications, certificates) · Verification (identity and company) · Network (profiles, connections, matching, opportunities, deals) · Messaging · Governance (motions, votes, proposals) · Petitions · Plans · Companies · Dues · Payments · Accounting (double-entry ledger) · Fees · Investment · Projects · Benefits · Analytics · Revenue sharing · API product (keys, metering, webhooks).

Each context ships its own service provider (`src/Infrastructure/Providers/*ServiceProvider.php`) and, where it has an API, its own route file (`routes/api_*.php`).

---

## 3. Request and write flow

```
HTTP request
  └─ middleware (locale, security headers, auth, API key, scope, throttle, metering)
      └─ Controller (Interfaces)
          └─ CommandBus / QueryBus (Shared\Bus)
              └─ Handler (Application)
                  └─ Aggregate / domain rules (Domain)
                      └─ Repository (Infrastructure → Eloquent → PostgreSQL)
                          └─ domain events → outbox table (same transaction)
```

**Command bus middleware**, outermost first:

1. `AuditLogMiddleware`: records who did what (`audit_logs`).
2. `IdempotencyMiddleware`: replays the stored result for a repeated idempotency key (`idempotency_keys`).
3. `TransactionMiddleware`: wraps the handler in a database transaction.

The **query bus** is the read side and runs no write middleware.

---

## 4. Events: transactional outbox

Domain events are inserted into `outbox_events` **in the same transaction** as the state change, so a change and its event can never diverge. A dedicated worker (`php artisan outbox:relay --loop`) publishes pending rows as `OutboxEventPublished`. `OutboxSubscriber` routes each event, by its versioned type name, to the registered listeners.

- Delivery is **at-least-once**; listeners are idempotent via `IdempotentListener` and the `processed_events` table.
- Failures are retried up to 8 attempts (`config/outbox.php`); operators can list and retry failed events with console commands.
- Examples: motion opened, closing soon and closed notify members; accounting, dues, fees, plans, network and revenue-share listeners react to domain events.

---

## 5. API platform

- **Versioning:** all routes under `/api/v1`; per-context route files are loaded by `routes/api.php`.
- **Documentation:** OpenAPI generated from a registry (`Shared\Api\OpenApi`); human docs in `docs/api/`.
- **Authentication:** API keys (hashed lookup) and Laravel Sanctum tokens.
- **Authorisation:** a scope catalogue (for example `directory:read`, `messages:write`, `motions:vote`, `webhooks:manage`). Scopes are granted by membership tier rank, and some additionally require an identity-verified member.
- **Rate limits:** per IP for guests (30/min); per key by tier (60, 300 and 1200 per minute). **Monthly quotas** per tier, metered by `MeterApiUsage` and rolled up daily (`api_usage`, `api_usage_daily`).
- **Conventions:** RFC 7807 problem-details errors, cursor pagination, ETag conditional requests, idempotency keys on writes.
- **Webhooks:** members register endpoints and subscriptions; deliveries are signed, retried and logged (`webhook_endpoints`, `webhook_deliveries`).

---

## 6. Security

- Email/password authentication with email verification, password-reset flow and **TOTP two-factor** (required for admin users by `EnsureAdminHasTwoFactor`; on by default and switchable with `AUTH_REQUIRE_ADMIN_TWO_FACTOR`; local demo/parity logins in development count as a passed second factor and must stay disabled in production).
- Role flags on `users` (`is_admin`, `is_finance`) and a member-standing service (`MemberAccess`) gating network features by tier and verification status.
- Identity and company verification workflows with reviewer decisions and audit events; sensitive uploads are purged on a schedule.
- `SecurityHeaders` middleware; throttling on public write endpoints; API keys are looked up by hash; signed webhook payloads.
- Audit trail for every command; a written security audit lives at `docs/security/2026-10-erp-security-audit.md`.

---

## 7. Data tier and scaling

- **PostgreSQL 16** is the production database (the project migrated from MySQL; see `docs/runbooks/postgres-cutover.md`). Postgres-specific features in use: `citext` (case-insensitive emails), `jsonb` (profile filters), `pg_trgm` trigram indexes (directory search), partial and covering indexes.
- **PgBouncer** in transaction-pooling mode fronts the app; migrations connect directly to Postgres because they need session-level features.
- **Read replicas** are supported via `DB_READ_HOSTS` with sticky reads (a request sees its own writes).
- **Money** is stored as integer minor units with a currency code and handled through the `Shared\Money` value object.
- **Accounting** is a double-entry ledger (journals, entries, lines, periods, fiscal years, reconciliation). Payments are modelled as intents, attempts and status history, with webhook receipts for idempotent gateway callbacks.
- **Redis** backs cache, sessions, rate limiting, queues and Reverb scaling.

---

## 8. Runtime topology and operations

All PHP services run the same image (`docker-compose.yml`).

| Service | Role |
|---|---|
| `nginx` | Web front, static assets, proxies to php-fpm |
| `app` | php-fpm application workers |
| `horizon` | Queue workers (Redis) |
| `outbox` | Continuous outbox relay |
| `reverb` | Websocket server for realtime messaging (scalable over Redis pub/sub) |
| `scheduler` | Runs scheduled commands |
| `migrate` | One-shot `migrate --force` before the others start |
| `pgbouncer`, `redis`, `postgres` | Data services |

Scheduled jobs include `votes:close-due` (every minute), `messages:notify-unread` (every 5 minutes), `api:usage-rollup` (daily), `audit:prune` and `verification:purge` (daily).

**Running it.** Local development: `composer setup` (installs, creates `.env`, generates the key, migrates, builds assets), then `composer dev` (`php artisan dev`) and `composer test`. Containers: `docker compose up` needs `APP_KEY`, `DB_PASSWORD`, `REVERB_APP_KEY` and `REVERB_APP_SECRET` set in the environment; mail defaults to the log driver and files to local disk until S3 and a mail transport are configured. Configuration is split into many small files in `config/` (for example `api.php`, `fees.php`, `payments.php`, `outbox.php`, `network.php`), most driven by environment variables.

**CI/CD** (GitHub Actions): Pint formatting, PHPStan (advisory), test suite on SQLite and on PostgreSQL 16, a migration round-trip on PostgreSQL, plus separate Docker build and deploy workflows. Runbooks (deploy, backup/restore, incident, Postgres cutover, audit and usage retention) are in `docs/runbooks/`. Load tests (k6) are in `tests/load`, performance notes in `docs/performance/`.

---

## 9. Presentation

Server-rendered Blade views in `resources/views`, grouped by feature (public site, member portal, admin, operator). Assets are built with Vite and Tailwind CSS 4. The interactive globe uses d3-geo, topojson and world-atlas. Content is bilingual (`lang/en`, `lang/fr`). The landing page is assembled by a single query (`ComposeLandingPage`) so the website and `GET /api/v1/landing-page` cannot drift apart.

---

## 10. Database overview

**135 tables, 150 foreign keys** (including framework tables). Tables are grouped by context below; the full column-level reference follows in section 12.

| Context | Tables |
|---|---|
| Identity and access | `users`, `password_reset_tokens`, `sessions`, `personal_access_tokens`, `notifications` |
| Content and site | `capabilities`, `sectors`, `metrics`, `engagement_models`, `pillars`, `narratives`, `insights`, `team_members`, `partner_categories`, `portfolio_engagements`, `events`, `site_settings`, `public_statistics`, `media_slots`, `confidential_inquiries` |
| Membership | `membership_tiers`, `membership_applications`, `membership_certificates`, `member_notes`, `membership_plans`, `plan_change_requests`, `plan_subscriptions` |
| Verification | `identity_verifications`, `company_verifications`, `verification_events` |
| Network | `member_profiles`, `connections`, `conversations`, `messages`, `opportunities`, `opportunity_responses`, `deals`, `deal_stage_changes`, `match_impressions`, `match_feedback` |
| Governance | `motions`, `motion_events`, `votes`, `proposals`, `proposal_events`, `proposal_supports`, `proposal_comments`, `proposal_comment_reports`, `petitions`, `petition_signatures`, `petition_certificates`, `petition_history` |
| Companies | `companies`, `company_branches`, `company_members`, `company_people`, `company_offerings`, `company_sector`, `company_documents`, `company_financial_reports`, `company_financial_revisions` |
| Dues, fees, payments | `dues_schedules`, `dues_invoices`, `dues_invoice_counters`, `dues_invoice_history`, `registration_invoices`, `fee_prices`, `tier_fees`, `fee_history`, `print_requests`, `payment_intents`, `payment_attempts`, `payment_status_history`, `payment_webhook_receipts`, `reconciliation_exceptions` |
| Accounting | `ledger_charts`, `ledger_accounts`, `ledger_journals`, `ledger_fiscal_years`, `ledger_periods`, `ledger_entries`, `ledger_lines`, `ledger_documents`, `ledger_budgets`, `ledger_statement_lines`, `ledger_sequences`, `ledger_audit` |
| Investment | `investment_opportunities`, `investment_interests`, `investment_follows`, `investment_documents`, `investment_activity`, `investor_profiles`, `growth_snapshots` |
| Projects and programmes | `projects`, `project_milestones`, `project_updates`, `project_update_attachments`, `project_kpis`, `project_kpi_readings`, `project_expenses`, `project_contributions`, `project_beneficiaries`, `project_beneficiary_reports`, `project_history`, `programme_files` |
| Benefits | `benefits`, `benefit_partners`, `benefit_vouchers`, `benefit_history` |
| Revenue sharing | `revenue_beneficiaries`, `revenue_split_rules`, `revenue_split_rule_shares`, `revenue_allocations`, `revenue_settlements`, `revenue_share_operators`, `revenue_share_audit` |
| API product | `api_usage`, `api_usage_daily`, `webhook_endpoints`, `webhook_deliveries` |
| Analytics | `analytics_daily_activity`, `analytics_daily_events`, `analytics_daily_members`, `analytics_motion_turnout` |
| Platform plumbing | `outbox_events`, `processed_events`, `idempotency_keys`, `audit_logs`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` |

### Key relationships (simplified)

`users` is the hub: most member-facing tables reference it. Only the principal relationships are drawn.

```mermaid
erDiagram
    users ||--o| member_profiles : has
    users ||--o{ connections : "requester / addressee"
    connections ||--o{ conversations : opens
    conversations ||--o{ messages : contains
    connections ||--o{ deals : "may become"
    opportunities ||--o{ deals : yields
    opportunities ||--o{ opportunity_responses : receives
    deals ||--o{ deal_stage_changes : tracks

    membership_tiers ||--o{ membership_applications : "applied for"
    membership_plans ||--o{ plan_subscriptions : subscribed
    membership_plans ||--o{ plan_change_requests : "from / to"
    users ||--o{ plan_subscriptions : holds

    motions ||--o{ votes : receives
    motions ||--o{ motion_events : logs
    motions ||--o{ proposals : "originates from"
    proposals ||--o{ proposal_comments : has
    proposals ||--o{ proposal_supports : has
    petitions ||--o{ petition_signatures : collects
    petition_signatures ||--o{ petition_certificates : issues

    companies ||--o{ company_members : employs
    companies ||--o{ company_documents : files
    companies ||--o{ company_financial_reports : reports
    companies }o--o{ sectors : "company_sector"
    company_verifications ||--o{ companies : "source of"
    companies ||--o{ investment_opportunities : raises
    investment_opportunities ||--o{ investment_interests : attracts
    investment_opportunities ||--o{ investment_documents : holds

    dues_schedules ||--o{ dues_invoices : generates
    dues_invoices ||--o{ dues_invoice_history : logs
    payment_intents ||--o{ payment_attempts : tries
    payment_intents ||--o{ payment_status_history : logs
    payment_intents ||--o{ payment_webhook_receipts : confirms
    payment_intents ||--o{ reconciliation_exceptions : flags

    ledger_charts ||--o{ ledger_accounts : defines
    ledger_fiscal_years ||--o{ ledger_periods : divides
    ledger_periods ||--o{ ledger_entries : contains
    ledger_journals ||--o{ ledger_entries : groups
    ledger_entries ||--o{ ledger_lines : debits-credits
    ledger_accounts ||--o{ ledger_lines : posted-to

    projects ||--o{ project_milestones : has
    projects ||--o{ project_expenses : spends
    projects ||--o{ project_contributions : funded-by
    projects ||--o{ project_kpis : measures
    project_kpis ||--o{ project_kpi_readings : records

    revenue_split_rules ||--o{ revenue_split_rule_shares : divides
    revenue_beneficiaries ||--o{ revenue_split_rule_shares : receives
    revenue_split_rules ||--o{ revenue_allocations : applies
    revenue_beneficiaries ||--o{ revenue_settlements : paid

    webhook_endpoints ||--o{ webhook_deliveries : sends
    benefit_partners ||--o{ benefits : offers
    benefits ||--o{ benefit_vouchers : issues
```

---

## 11. Notes for the reader

1. **Source of truth.** The schema below was generated mechanically from the project's migrations (`database/migrations`, 90+ files) by running them to completion on a scratch database. Re-generate rather than hand-edit.
2. **Engine differences.** The extraction used SQLite, so column types appear in SQLite's simplified vocabulary (`varchar`, `integer`, `text`, `datetime`). On production PostgreSQL several columns are stronger: emails are `citext`, profile filter columns are `jsonb`, ids are `bigint`/`uuid`, money columns are `bigint` minor units. Trigram (GIN) search indexes, partial unique indexes ("one active payment intent per payable", "one pending plan request per member") and `CREATE INDEX CONCURRENTLY` indexes are Postgres-only and may not be listed. Read the migrations for those.
3. **Foreign keys.** Only database-level foreign keys are shown (150). Some links are polymorphic or by reference code (for example payables, ledger documents, outbox aggregates) and are enforced in application code.
4. **Architectural drift.** See the note in section 2: the layering is partly enforced by convention only.
5. **Existing docs.** `README.md` still describes the early MySQL-era state and is out of date; this document and `docs/api/*`, `docs/runbooks/*` and `docs/superpowers/specs/2026-10-02-api-first-cqrs-platform-design.md` are the better references.

---

## 12. Full column-level schema

### `analytics_daily_activity`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `date` | date | NOT NULL |  |  |
| `metric` | varchar | NOT NULL |  |  |
| `value` | integer | NOT NULL | `'0'` |  |

Indexes: `UNIQUE (date, metric)`

### `analytics_daily_events`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `date` | date | NOT NULL |  |  |
| `metric` | varchar | NOT NULL |  |  |
| `bucket` | varchar | NOT NULL | `''` |  |
| `currency` | varchar | NOT NULL | `''` |  |
| `count` | integer | NOT NULL | `'0'` |  |
| `amount_minor` | integer | NOT NULL | `'0'` |  |

Indexes: `(metric, date)`; `UNIQUE (date, metric, bucket, currency)`

### `analytics_daily_members`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `date` | date | NOT NULL |  |  |
| `dimension` | varchar | NOT NULL |  |  |
| `bucket` | varchar | NOT NULL |  |  |
| `new_count` | integer | NOT NULL | `'0'` |  |
| `total_count` | integer | NOT NULL | `'0'` |  |

Indexes: `UNIQUE (date, dimension, bucket)`

### `analytics_motion_turnout`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `motion_id` | integer | NOT NULL |  |  |
| `title` | varchar | NOT NULL |  |  |
| `status` | varchar | NOT NULL |  |  |
| `opens_at` | datetime | null |  |  |
| `closes_at` | datetime | null |  |  |
| `eligible_voters` | integer | NOT NULL | `'0'` |  |
| `votes_cast` | integer | NOT NULL | `'0'` |  |
| `turnout_bp` | integer | NOT NULL | `'0'` |  |
| `rolled_up_at` | datetime | NOT NULL |  |  |

Indexes: `UNIQUE (motion_id)`

### `api_usage`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `token_id` | integer | null |  |  |
| `user_id` | integer | NOT NULL |  |  |
| `method` | varchar | NOT NULL |  |  |
| `endpoint` | varchar | NOT NULL |  |  |
| `status` | integer | NOT NULL |  |  |
| `latency_ms` | integer | NOT NULL |  |  |
| `created_at` | datetime | NOT NULL | `CURRENT_TIMESTAMP` |  |

Indexes: `(created_at)`; `(token_id, created_at)`; `(user_id, created_at)`

### `api_usage_daily`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `date` | date | NOT NULL |  |  |
| `token_id` | integer | null |  |  |
| `user_id` | integer | NOT NULL |  |  |
| `method` | varchar | NOT NULL |  |  |
| `endpoint` | varchar | NOT NULL |  |  |
| `requests` | integer | NOT NULL |  |  |
| `errors` | integer | NOT NULL |  |  |
| `avg_latency_ms` | integer | NOT NULL |  |  |
| `max_latency_ms` | integer | NOT NULL |  |  |

Indexes: `(date)`; `(user_id, date)`

### `audit_logs`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `command` | varchar | NOT NULL |  |  |
| `actor_id` | varchar | null |  |  |
| `ip` | varchar | null |  |  |
| `outcome` | varchar | NOT NULL |  |  |
| `error` | text | null |  |  |
| `duration_ms` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |

Indexes: `(command)`; `(actor_id, created_at)`

### `benefit_history`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `subject_type` | varchar | NOT NULL |  |  |
| `subject_id` | integer | NOT NULL |  |  |
| `actor_id` | integer | null |  | FK → users.id (set null) |
| `action` | varchar | NOT NULL |  |  |
| `details` | text | null |  |  |
| `created_at` | datetime | NOT NULL | `CURRENT_TIMESTAMP` |  |

Indexes: `(actor_id)`; `(subject_type, subject_id)`

### `benefit_partners`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `name` | varchar | NOT NULL |  |  |
| `slug` | varchar | NOT NULL |  |  |
| `website` | varchar | null |  |  |
| `contact_email` | varchar | null |  |  |
| `description` | text | null |  |  |
| `user_id` | integer | null |  | FK → users.id (set null) |
| `is_active` | tinyint(1) | NOT NULL | `'1'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (slug)`; `(user_id)`

### `benefit_vouchers`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `benefit_id` | integer | NOT NULL |  | FK → benefits.id (cascade) |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `code` | varchar | NOT NULL |  |  |
| `verify_token` | varchar | NOT NULL |  |  |
| `status` | varchar | NOT NULL | `'issued'` |  |
| `issued_at` | datetime | NOT NULL |  |  |
| `expires_at` | datetime | null |  |  |
| `redeemed_at` | datetime | null |  |  |
| `redeemed_by` | integer | null |  | FK → users.id (set null) |
| `redemption_note` | varchar | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(status)`; `UNIQUE (verify_token)`; `UNIQUE (code)`; `(redeemed_at)`; `(redeemed_by)`; `(user_id, benefit_id)`; `(benefit_id)`

### `benefits`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `partner_id` | integer | NOT NULL |  | FK → benefit_partners.id (cascade) |
| `title` | varchar | NOT NULL |  |  |
| `slug` | varchar | NOT NULL |  |  |
| `category` | varchar | NOT NULL |  |  |
| `summary` | varchar | NOT NULL |  |  |
| `description` | text | null |  |  |
| `terms` | text | null |  |  |
| `kind` | varchar | NOT NULL | `'discount_percent'` |  |
| `value` | integer | null |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `min_tier_rank` | integer | NOT NULL | `'1'` |  |
| `requires_good_standing` | tinyint(1) | NOT NULL | `'1'` |  |
| `per_member_limit` | integer | null |  |  |
| `total_limit` | integer | null |  |  |
| `claimed_count` | integer | NOT NULL | `'0'` |  |
| `starts_at` | datetime | null |  |  |
| `ends_at` | datetime | null |  |  |
| `status` | varchar | NOT NULL | `'draft'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(status)`; `(category)`; `UNIQUE (slug)`; `(partner_id)`

### `cache`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `key` | varchar | NOT NULL |  | PK |
| `value` | text | NOT NULL |  |  |
| `expiration` | integer | NOT NULL |  |  |

Indexes: `(expiration)`; `UNIQUE (key)`

### `cache_locks`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `key` | varchar | NOT NULL |  | PK |
| `owner` | varchar | NOT NULL |  |  |
| `expiration` | integer | NOT NULL |  |  |

Indexes: `(expiration)`; `UNIQUE (key)`

### `capabilities`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `title` | varchar | NOT NULL |  |  |
| `summary` | text | NOT NULL |  |  |
| `icon` | varchar | NOT NULL |  |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `is_featured` | tinyint(1) | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (slug)`

### `companies`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `legal_name` | varchar | NOT NULL |  |  |
| `trade_name` | varchar | null |  |  |
| `registration_number` | varchar | null |  |  |
| `tax_id` | text | null |  |  |
| `tax_id_last4` | varchar | null |  |  |
| `legal_form` | varchar | null |  |  |
| `size_band` | varchar | null |  |  |
| `employees_count` | integer | null |  |  |
| `founded_year` | integer | null |  |  |
| `region` | varchar | null |  |  |
| `city` | varchar | null |  |  |
| `address` | text | null |  |  |
| `website` | varchar | null |  |  |
| `phone` | varchar | null |  |  |
| `email` | varchar | null |  |  |
| `logo_path` | varchar | null |  |  |
| `description` | text | null |  |  |
| `status` | varchar | NOT NULL | `'active'` |  |
| `legacy_sectors` | text | null |  |  |
| `source_verification_id` | integer | null |  | FK → company_verifications.id (set null) |
| `created_by` | integer | null |  | FK → users.id (set null) |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `deleted_at` | datetime | null |  |  |
| `public_listing` | tinyint(1) | NOT NULL | `'0'` |  |

Indexes: `(public_listing)`; `(created_by)`; `UNIQUE (source_verification_id)`; `(status)`; `(region)`; `(registration_number)`; `UNIQUE (slug)`

### `company_branches`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `company_id` | integer | NOT NULL |  | FK → companies.id (cascade) |
| `name` | varchar | NOT NULL |  |  |
| `region` | varchar | null |  |  |
| `city` | varchar | null |  |  |
| `address` | text | null |  |  |
| `phone` | varchar | null |  |  |
| `is_headquarters` | tinyint(1) | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(company_id)`

### `company_documents`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `company_id` | integer | NOT NULL |  | FK → companies.id (cascade) |
| `type` | varchar | NOT NULL |  |  |
| `path` | varchar | NOT NULL |  |  |
| `original_name` | varchar | NOT NULL |  |  |
| `mime` | varchar | NOT NULL |  |  |
| `size` | integer | NOT NULL |  |  |
| `issued_at` | date | null |  |  |
| `expires_at` | date | null |  |  |
| `status` | varchar | NOT NULL | `'pending'` |  |
| `review_note` | text | null |  |  |
| `uploaded_by` | integer | null |  | FK → users.id (set null) |
| `reviewed_by` | integer | null |  | FK → users.id (set null) |
| `reviewed_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(reviewed_by)`; `(uploaded_by)`; `(status)`; `(expires_at)`; `(company_id)`

### `company_financial_reports`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `company_id` | integer | NOT NULL |  | FK → companies.id (cascade) |
| `fiscal_year` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `revenue_minor` | integer | null |  |  |
| `cost_of_sales_minor` | integer | null |  |  |
| `operating_expenses_minor` | integer | null |  |  |
| `net_profit_minor` | integer | null |  |  |
| `employees` | integer | null |  |  |
| `exports_minor` | integer | null |  |  |
| `investment_minor` | integer | null |  |  |
| `attachment_path` | varchar | null |  |  |
| `attachment_name` | varchar | null |  |  |
| `attachment_mime` | varchar | null |  |  |
| `status` | varchar | NOT NULL | `'draft'` |  |
| `revision` | integer | NOT NULL | `'1'` |  |
| `submitted_by` | integer | null |  | FK → users.id (set null) |
| `submitted_at` | datetime | null |  |  |
| `reviewed_by` | integer | null |  | FK → users.id (set null) |
| `reviewed_at` | datetime | null |  |  |
| `review_note` | text | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(reviewed_by)`; `(submitted_by)`; `(status)`; `(fiscal_year)`; `UNIQUE (company_id, fiscal_year)`

### `company_financial_revisions`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `report_id` | integer | NOT NULL |  | FK → company_financial_reports.id (cascade) |
| `revision` | integer | NOT NULL |  |  |
| `status` | varchar | NOT NULL |  |  |
| `snapshot` | text | NOT NULL |  |  |
| `created_by` | integer | null |  | FK → users.id (set null) |
| `created_at` | datetime | null |  |  |

Indexes: `(created_by)`; `(report_id)`; `UNIQUE (report_id, revision)`

### `company_members`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `company_id` | integer | NOT NULL |  | FK → companies.id (cascade) |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `role` | varchar | NOT NULL |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (user_id)`; `(company_id)`

### `company_offerings`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `company_id` | integer | NOT NULL |  | FK → companies.id (cascade) |
| `kind` | varchar | NOT NULL |  |  |
| `name` | varchar | NOT NULL |  |  |
| `description` | text | null |  |  |
| `category` | varchar | null |  |  |
| `hs_code` | varchar | null |  |  |
| `unit` | varchar | null |  |  |
| `price_from_minor` | integer | null |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `is_export` | tinyint(1) | NOT NULL | `'0'` |  |
| `is_published` | tinyint(1) | NOT NULL | `'1'` |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(company_id)`

### `company_people`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `company_id` | integer | NOT NULL |  | FK → companies.id (cascade) |
| `full_name` | varchar | NOT NULL |  |  |
| `role` | varchar | NOT NULL |  |  |
| `title` | varchar | null |  |  |
| `email` | varchar | null |  |  |
| `phone` | varchar | null |  |  |
| `is_public` | tinyint(1) | NOT NULL | `'0'` |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(company_id)`

### `company_sector`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `company_id` | integer | NOT NULL |  | FK → companies.id (cascade) |
| `sector_id` | integer | NOT NULL |  | FK → sectors.id (cascade) |
| `is_primary` | tinyint(1) | NOT NULL | `'0'` |  |

Indexes: `(sector_id)`; `UNIQUE (company_id, sector_id)`

### `company_verifications`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `status` | varchar | NOT NULL | `'draft'` |  |
| `company_name` | varchar | NOT NULL |  |  |
| `trading_name` | varchar | null |  |  |
| `registration_number` | varchar | null |  |  |
| `tax_id_last4` | varchar | null |  |  |
| `country` | varchar | null |  |  |
| `incorporation_date` | date | null |  |  |
| `website` | varchar | null |  |  |
| `registered_address` | text | null |  |  |
| `applicant_role` | varchar | null |  |  |
| `sectors` | text | null |  |  |
| `documents` | text | null |  |  |
| `consent_at` | datetime | null |  |  |
| `consent_version` | varchar | null |  |  |
| `submitted_at` | datetime | null |  |  |
| `reviewed_by` | integer | null |  | FK → users.id (set null) |
| `reviewed_at` | datetime | null |  |  |
| `rejection_reason` | text | null |  |  |
| `reviewer_notes` | text | null |  |  |
| `expires_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `last_step` | integer | NOT NULL | `'1'` |  |
| `info_request` | text | null |  |  |
| `in_review_at` | datetime | null |  |  |
| `files_purged_at` | datetime | null |  |  |

Indexes: `(reviewed_by)`; `(user_id)`; `(status)`

### `confidential_inquiries`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `reference` | varchar | NOT NULL |  |  |
| `name` | varchar | NOT NULL |  |  |
| `organisation` | varchar | null |  |  |
| `email` | varchar | NOT NULL |  |  |
| `phone` | varchar | null |  |  |
| `country` | varchar | null |  |  |
| `interest` | varchar | NOT NULL |  |  |
| `brief` | text | NOT NULL |  |  |
| `status` | varchar | NOT NULL |  |  |
| `submitted_at` | datetime | NOT NULL |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (reference)`

### `connections`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `requester_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `addressee_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `kind` | varchar | NOT NULL | `'connect'` |  |
| `status` | varchar | NOT NULL | `'pending'` |  |
| `message` | text | null |  |  |
| `topic` | varchar | null |  |  |
| `shared_sectors` | text | null |  |  |
| `match_score` | integer | null |  |  |
| `responded_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `blocked_by` | integer | null |  | FK → users.id (set null) |

Indexes: `(blocked_by)`; `UNIQUE (pair_low, pair_high)`; `(status)`; `UNIQUE (requester_id, addressee_id)`; `(addressee_id)`

### `conversations`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `connection_id` | integer | NOT NULL |  | FK → connections.id (cascade) |
| `last_message_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (connection_id)`

### `deal_stage_changes`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `deal_id` | integer | NOT NULL |  | FK → deals.id (cascade) |
| `changed_by` | integer | null |  | FK → users.id (set null) |
| `from_stage` | varchar | null |  |  |
| `to_stage` | varchar | NOT NULL |  |  |
| `value_minor` | integer | null |  |  |
| `currency` | varchar | null |  |  |
| `changed_at` | datetime | NOT NULL |  |  |

Indexes: `(changed_by)`; `(deal_id)`

### `deals`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `owner_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `counterparty_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `connection_id` | integer | null |  | FK → connections.id (set null) |
| `opportunity_id` | integer | null |  | FK → opportunities.id (set null) |
| `title` | varchar | NOT NULL |  |  |
| `stage` | varchar | NOT NULL | `'lead'` |  |
| `value_minor` | integer | null |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `lost_reason` | varchar | null |  |  |
| `closed_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(stage, closed_at)`; `(opportunity_id)`; `(connection_id)`; `(counterparty_id)`; `(owner_id)`

### `dues_invoice_counters`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `year` | integer | NOT NULL |  | PK |
| `last_number` | integer | NOT NULL | `'0'` |  |

### `dues_invoice_history`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `invoice_id` | integer | NOT NULL |  | FK → dues_invoices.id (cascade) |
| `from_status` | varchar | null |  |  |
| `to_status` | varchar | NOT NULL |  |  |
| `actor_id` | integer | null |  | FK → users.id (set null) |
| `reason` | text | null |  |  |
| `created_at` | datetime | NOT NULL |  |  |

### `dues_invoices`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `number` | varchar | NOT NULL |  |  |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `company_id` | integer | null |  |  |
| `schedule_id` | integer | null |  | FK → dues_schedules.id (set null) |
| `year` | integer | NOT NULL |  |  |
| `tier_slug` | varchar | NOT NULL |  |  |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `status` | varchar | NOT NULL | `'issued'` |  |
| `due_date` | date | NOT NULL |  |  |
| `grace_until` | date | NOT NULL |  |  |
| `issued_at` | datetime | NOT NULL |  |  |
| `paid_at` | datetime | null |  |  |
| `intent_id` | varchar | null |  |  |
| `waived_by` | integer | null |  | FK → users.id (set null) |
| `waived_reason` | text | null |  |  |
| `last_reminded_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(intent_id)`; `(company_id)`; `UNIQUE (number)`; `(year, status)`; `(status, grace_until)`; `UNIQUE (user_id, year)`

### `dues_schedules`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `tier_slug` | varchar | NOT NULL |  |  |
| `year` | integer | NOT NULL |  |  |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `due_date` | date | NOT NULL |  |  |
| `grace_days` | integer | NOT NULL | `'30'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(year)`; `UNIQUE (tier_slug, year)`

### `engagement_models`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `name` | varchar | NOT NULL |  |  |
| `summary` | text | NOT NULL |  |  |
| `icon` | varchar | NOT NULL |  |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (slug)`

### `events`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `name` | varchar | NOT NULL |  |  |
| `date` | date | NOT NULL |  |  |
| `location` | varchar | NOT NULL |  |  |
| `description` | text | NOT NULL |  |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (slug)`

### `failed_jobs`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `uuid` | varchar | NOT NULL |  |  |
| `connection` | varchar | NOT NULL |  |  |
| `queue` | varchar | NOT NULL |  |  |
| `payload` | text | NOT NULL |  |  |
| `exception` | text | NOT NULL |  |  |
| `failed_at` | datetime | NOT NULL | `CURRENT_TIMESTAMP` |  |

Indexes: `UNIQUE (uuid)`; `(connection, queue, failed_at)`

### `fee_history`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `subject_type` | varchar | NOT NULL |  |  |
| `subject_id` | varchar | NOT NULL |  |  |
| `action` | varchar | NOT NULL |  |  |
| `from_value` | varchar | null |  |  |
| `to_value` | varchar | null |  |  |
| `actor_id` | integer | null |  | FK → users.id (set null) |
| `note` | varchar | null |  |  |
| `created_at` | datetime | NOT NULL |  |  |

Indexes: `(actor_id)`; `(subject_type, subject_id)`

### `fee_prices`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `code` | varchar | NOT NULL |  |  |
| `label` | varchar | NOT NULL |  |  |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (code)`

### `growth_snapshots`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `group_by` | varchar | NOT NULL |  |  |
| `fiscal_year` | integer | NOT NULL |  |  |
| `payload` | text | NOT NULL |  |  |
| `computed_at` | datetime | NOT NULL |  |  |

Indexes: `UNIQUE (group_by, fiscal_year)`

### `idempotency_keys`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `scope` | varchar | NOT NULL |  |  |
| `key` | varchar | NOT NULL |  |  |
| `request_hash` | varchar | NOT NULL |  |  |
| `completed` | tinyint(1) | NOT NULL | `'0'` |  |
| `result` | text | null |  |  |
| `created_at` | datetime | null |  |  |

Indexes: `UNIQUE (scope, key)`

### `identity_verifications`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `status` | varchar | NOT NULL | `'draft'` |  |
| `document_type` | varchar | null |  |  |
| `document_country` | varchar | null |  |  |
| `document_number_last4` | varchar | null |  |  |
| `full_name_on_document` | varchar | null |  |  |
| `date_of_birth_encrypted` | text | null |  |  |
| `document_expiry` | date | null |  |  |
| `files` | text | null |  |  |
| `consent_at` | datetime | null |  |  |
| `consent_version` | varchar | null |  |  |
| `submitted_at` | datetime | null |  |  |
| `reviewed_by` | integer | null |  | FK → users.id (set null) |
| `reviewed_at` | datetime | null |  |  |
| `rejection_reason` | text | null |  |  |
| `reviewer_notes` | text | null |  |  |
| `expires_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `last_step` | integer | NOT NULL | `'1'` |  |
| `info_request` | text | null |  |  |
| `in_review_at` | datetime | null |  |  |
| `files_purged_at` | datetime | null |  |  |

Indexes: `(reviewed_by)`; `(user_id)`; `(status)`

### `insights`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `title` | varchar | NOT NULL |  |  |
| `category` | varchar | NOT NULL |  |  |
| `excerpt` | text | NOT NULL |  |  |
| `body` | text | NOT NULL |  |  |
| `published_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (slug)`

### `investment_activity`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `opportunity_id` | integer | null |  | FK → investment_opportunities.id (cascade) |
| `actor_id` | integer | null |  | FK → users.id (set null) |
| `action` | varchar | NOT NULL |  |  |
| `subject_type` | varchar | null |  |  |
| `subject_id` | integer | null |  |  |
| `note` | text | null |  |  |
| `created_at` | datetime | null |  |  |

Indexes: `(action)`; `(actor_id)`; `(opportunity_id)`; `(subject_type, subject_id)`

### `investment_documents`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `opportunity_id` | integer | NOT NULL |  | FK → investment_opportunities.id (cascade) |
| `kind` | varchar | NOT NULL |  |  |
| `path` | varchar | NOT NULL |  |  |
| `original_name` | varchar | NOT NULL |  |  |
| `mime` | varchar | NOT NULL |  |  |
| `size` | integer | NOT NULL |  |  |
| `uploaded_by` | integer | null |  | FK → users.id (set null) |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `staff_visible` | tinyint(1) | NOT NULL | `'0'` |  |

Indexes: `(uploaded_by)`; `(opportunity_id)`

### `investment_follows`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `opportunity_id` | integer | NOT NULL |  | FK → investment_opportunities.id (cascade) |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `created_at` | datetime | null |  |  |

Indexes: `(user_id)`; `(opportunity_id)`; `UNIQUE (opportunity_id, user_id)`

### `investment_interests`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `opportunity_id` | integer | NOT NULL |  | FK → investment_opportunities.id (cascade) |
| `investor_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `wants_documents` | tinyint(1) | NOT NULL | `'0'` |  |
| `ticket_minor` | integer | null |  |  |
| `message` | text | null |  |  |
| `access` | varchar | NOT NULL | `'none'` |  |
| `decided_by` | integer | null |  | FK → users.id (set null) |
| `decided_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(decided_by)`; `(access)`; `(investor_id)`; `(opportunity_id)`; `UNIQUE (opportunity_id, investor_id)`

### `investment_opportunities`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `company_id` | integer | NOT NULL |  | FK → companies.id (cascade) |
| `created_by` | integer | null |  | FK → users.id (set null) |
| `title` | varchar | NOT NULL |  |  |
| `summary` | text | null |  |  |
| `amount_sought_minor` | integer | NOT NULL |  |  |
| `min_ticket_minor` | integer | null |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `instrument` | varchar | NOT NULL |  |  |
| `stage` | varchar | null |  |  |
| `use_of_funds` | text | null |  |  |
| `traction` | text | null |  |  |
| `assets` | text | null |  |  |
| `team` | text | null |  |  |
| `share_financials` | tinyint(1) | NOT NULL | `'0'` |  |
| `deadline` | date | null |  |  |
| `status` | varchar | NOT NULL | `'draft'` |  |
| `close_reason` | varchar | null |  |  |
| `is_hidden` | tinyint(1) | NOT NULL | `'0'` |  |
| `moderation_note` | text | null |  |  |
| `published_at` | datetime | null |  |  |
| `closed_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(status)`; `(stage)`; `(instrument)`; `(created_by)`; `(company_id)`

### `investor_profiles`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `organisation` | varchar | null |  |  |
| `kind` | varchar | NOT NULL | `'individual'` |  |
| `bio` | text | null |  |  |
| `status` | varchar | NOT NULL | `'pending'` |  |
| `reviewed_by` | integer | null |  | FK → users.id (set null) |
| `reviewed_at` | datetime | null |  |  |
| `review_note` | text | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(reviewed_by)`; `(status)`; `UNIQUE (user_id)`

### `job_batches`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | varchar | NOT NULL |  | PK |
| `name` | varchar | NOT NULL |  |  |
| `total_jobs` | integer | NOT NULL |  |  |
| `pending_jobs` | integer | NOT NULL |  |  |
| `failed_jobs` | integer | NOT NULL |  |  |
| `failed_job_ids` | text | NOT NULL |  |  |
| `options` | text | null |  |  |
| `cancelled_at` | integer | null |  |  |
| `created_at` | integer | NOT NULL |  |  |
| `finished_at` | integer | null |  |  |

Indexes: `UNIQUE (id)`

### `jobs`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `queue` | varchar | NOT NULL |  |  |
| `payload` | text | NOT NULL |  |  |
| `attempts` | integer | NOT NULL |  |  |
| `reserved_at` | integer | null |  |  |
| `available_at` | integer | NOT NULL |  |  |
| `created_at` | integer | NOT NULL |  |  |

Indexes: `(queue)`

### `ledger_accounts`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `chart` | varchar | NOT NULL |  | FK → ledger_charts.code |
| `code` | varchar | NOT NULL |  |  |
| `name` | varchar | NOT NULL |  |  |
| `class` | integer | NOT NULL |  |  |
| `type` | varchar | NOT NULL |  |  |
| `parent_id` | integer | null |  | FK → ledger_accounts.id (set null) |
| `is_active` | tinyint(1) | NOT NULL | `'1'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(parent_id)`; `UNIQUE (chart, code)`

### `ledger_audit`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `action` | varchar | NOT NULL |  |  |
| `subject_type` | varchar | NOT NULL |  |  |
| `subject_id` | varchar | NOT NULL |  |  |
| `actor_id` | integer | null |  |  |
| `data` | text | null |  |  |
| `created_at` | datetime | NOT NULL |  |  |

Indexes: `(actor_id)`; `(subject_type, subject_id)`

### `ledger_budgets`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `fiscal_year` | integer | NOT NULL |  |  |
| `account_code` | varchar | null |  |  |
| `project_id` | integer | null |  |  |
| `label` | varchar | NOT NULL |  |  |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(project_id)`; `UNIQUE (fiscal_year, account_code, project_id)`

### `ledger_charts`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `code` | varchar | NOT NULL |  | PK |
| `name` | varchar | NOT NULL |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (code)`

### `ledger_documents`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `kind` | varchar | NOT NULL |  |  |
| `number` | varchar | NOT NULL |  |  |
| `year` | integer | NOT NULL |  |  |
| `sequence` | integer | NOT NULL |  |  |
| `entry_id` | integer | null |  | FK → ledger_entries.id |
| `member_id` | integer | null |  |  |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL |  |  |
| `description` | varchar | NOT NULL |  |  |
| `source_type` | varchar | NOT NULL |  |  |
| `source_id` | varchar | NOT NULL |  |  |
| `issued_at` | datetime | NOT NULL |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (number)`; `(member_id)`; `(entry_id)`; `UNIQUE (kind, year, sequence)`; `UNIQUE (kind, source_type, source_id)`

### `ledger_entries`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `number` | varchar | NOT NULL |  |  |
| `journal_code` | varchar | NOT NULL |  | FK → ledger_journals.code |
| `fiscal_year` | integer | NOT NULL |  |  |
| `sequence` | integer | NOT NULL |  |  |
| `entry_date` | date | NOT NULL |  |  |
| `period_id` | integer | NOT NULL |  | FK → ledger_periods.id |
| `chart` | varchar | NOT NULL |  |  |
| `description` | varchar | NOT NULL |  |  |
| `reference` | varchar | null |  |  |
| `total_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL |  |  |
| `source_type` | varchar | NOT NULL |  |  |
| `source_id` | varchar | NOT NULL |  |  |
| `event_id` | varchar | null |  |  |
| `posted_by` | integer | null |  |  |
| `reversal_of` | integer | null |  | FK → ledger_entries.id |
| `posted_at` | datetime | NOT NULL |  |  |

Indexes: `UNIQUE (reversal_of)`; `UNIQUE (event_id)`; `UNIQUE (number)`; `(reference)`; `(entry_date, id)`; `(period_id)`; `UNIQUE (journal_code, fiscal_year, sequence)`; `UNIQUE (source_type, source_id)`

### `ledger_fiscal_years`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `year` | integer | NOT NULL |  |  |
| `status` | varchar | NOT NULL | `'open'` |  |
| `closed_at` | datetime | null |  |  |
| `closed_by` | integer | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (year)`

### `ledger_journals`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `code` | varchar | NOT NULL |  | PK |
| `name` | varchar | NOT NULL |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (code)`

### `ledger_lines`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `entry_id` | integer | NOT NULL |  | FK → ledger_entries.id |
| `account_id` | integer | NOT NULL |  | FK → ledger_accounts.id |
| `account_code` | varchar | NOT NULL |  |  |
| `debit_minor` | integer | NOT NULL | `'0'` |  |
| `credit_minor` | integer | NOT NULL | `'0'` |  |
| `currency` | varchar | NOT NULL |  |  |
| `entry_date` | date | NOT NULL |  |  |
| `project_id` | integer | null |  |  |
| `member_id` | integer | null |  |  |
| `memo` | varchar | null |  |  |

Indexes: `(member_id)`; `(project_id, entry_date)`; `(account_id, entry_date)`; `(entry_id)`

### `ledger_periods`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `fiscal_year_id` | integer | NOT NULL |  | FK → ledger_fiscal_years.id |
| `year` | integer | NOT NULL |  |  |
| `month` | integer | NOT NULL |  |  |
| `status` | varchar | NOT NULL | `'open'` |  |
| `closed_at` | datetime | null |  |  |
| `closed_by` | integer | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(fiscal_year_id)`; `UNIQUE (year, month)`

### `ledger_sequences`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `name` | varchar | NOT NULL |  | PK |
| `year` | integer | NOT NULL |  | PK |
| `last_value` | integer | NOT NULL | `'0'` |  |

Indexes: `UNIQUE (name, year)`

### `ledger_statement_lines`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `source` | varchar | NOT NULL |  |  |
| `external_ref` | varchar | NOT NULL |  |  |
| `txn_date` | date | NOT NULL |  |  |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL |  |  |
| `description` | varchar | null |  |  |
| `matched_line_id` | integer | null |  | FK → ledger_lines.id |
| `matched_at` | datetime | null |  |  |
| `imported_by` | integer | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (matched_line_id)`; `(source, matched_line_id)`; `UNIQUE (source, external_ref)`

### `match_feedback`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `rater_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `subject_type` | varchar | NOT NULL |  |  |
| `subject_id` | integer | NOT NULL |  |  |
| `useful` | tinyint(1) | NOT NULL |  |  |
| `reasons` | text | null |  |  |
| `score` | integer | null |  |  |
| `score_band` | varchar | NOT NULL |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(score_band, useful)`; `(rater_id)`; `UNIQUE (rater_id, subject_type, subject_id)`

### `match_impressions`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `viewer_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `subject_type` | varchar | NOT NULL | `'member'` |  |
| `subject_id` | integer | NOT NULL |  |  |
| `score` | integer | NOT NULL |  |  |
| `score_band` | varchar | NOT NULL |  |  |
| `surface` | varchar | NOT NULL |  |  |
| `shown_at` | datetime | NOT NULL |  |  |

Indexes: `(shown_at)`; `(subject_type, subject_id)`; `(viewer_id)`

### `media_slots`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `slot` | varchar | NOT NULL |  | PK |
| `disk` | varchar | NOT NULL |  |  |
| `path` | varchar | NOT NULL |  |  |
| `credit` | varchar | NOT NULL |  |  |
| `original_name` | varchar | null |  |  |
| `uploaded_by` | integer | null |  | FK → users.id (set null) |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (slot)`

### `member_notes`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `membership_application_id` | integer | NOT NULL |  | FK → membership_applications.id (cascade) |
| `author_id` | integer | null |  | FK → users.id (set null) |
| `body` | text | NOT NULL |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(membership_application_id, created_at)`

### `member_profiles`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `slug` | varchar | null |  |  |
| `display_name` | varchar | null |  |  |
| `headline` | varchar | null |  |  |
| `bio` | text | null |  |  |
| `avatar_path` | varchar | null |  |  |
| `cover_path` | varchar | null |  |  |
| `city` | varchar | null |  |  |
| `country` | varchar | null |  |  |
| `timezone` | varchar | null |  |  |
| `languages` | text | null |  |  |
| `sectors` | text | null |  |  |
| `supply_chain_roles` | text | null |  |  |
| `seeking_kinds` | text | null |  |  |
| `seeking_summary` | text | null |  |  |
| `offering_summary` | text | null |  |  |
| `services` | text | null |  |  |
| `portfolio` | text | null |  |  |
| `website` | varchar | null |  |  |
| `linkedin_url` | varchar | null |  |  |
| `public_email` | varchar | null |  |  |
| `organisation_name` | varchar | null |  |  |
| `organisation_role` | varchar | null |  |  |
| `organisation_size` | varchar | null |  |  |
| `organisation_website` | varchar | null |  |  |
| `visibility` | varchar | NOT NULL | `'members'` |  |
| `open_to_collaboration` | tinyint(1) | NOT NULL | `'1'` |  |
| `completeness` | integer | NOT NULL | `'0'` |  |
| `completed_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `search_text` | text | null |  |  |

Indexes: `UNIQUE (slug)`; `UNIQUE (user_id)`

### `membership_applications`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `reference` | varchar | NOT NULL |  |  |
| `tier_id` | integer | NOT NULL |  | FK → membership_tiers.id |
| `applicant_name` | varchar | NOT NULL |  |  |
| `organisation` | varchar | null |  |  |
| `email` | varchar | NOT NULL |  |  |
| `phone` | varchar | null |  |  |
| `country` | varchar | null |  |  |
| `statement` | text | NOT NULL |  |  |
| `status` | varchar | NOT NULL |  |  |
| `submitted_at` | datetime | NOT NULL |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `member_id` | varchar | null |  |  |
| `standing` | varchar | NOT NULL | `'active'` |  |
| `standing_reason` | text | null |  |  |
| `standing_changed_at` | datetime | null |  |  |
| `account_manager_id` | integer | null |  | FK → users.id (set null) |

Indexes: `(standing)`; `(tier_id)`; `UNIQUE (reference)`; `UNIQUE (member_id)`

### `membership_certificates`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `application_reference` | varchar | NOT NULL |  |  |
| `member_id` | varchar | NOT NULL |  |  |
| `serial` | varchar | null |  |  |
| `verify_token` | varchar | NOT NULL |  |  |
| `issued_at` | datetime | NOT NULL |  |  |
| `valid_through` | datetime | NOT NULL |  |  |
| `revoked_at` | datetime | null |  |  |
| `revoked_reason` | varchar | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `pdf_path` | varchar | null |  |  |
| `pdf_sha256` | varchar | null |  |  |
| `pdf_signature` | varchar | null |  |  |
| `pdf_data_hash` | varchar | null |  |  |
| `pdf_issued_at` | datetime | null |  |  |

Indexes: `UNIQUE (verify_token)`; `UNIQUE (serial)`; `(member_id)`; `(application_reference)`

### `membership_plans`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `tier_slug` | varchar | NOT NULL |  |  |
| `slug` | varchar | NOT NULL |  |  |
| `name` | varchar | NOT NULL |  |  |
| `tagline` | varchar | null |  |  |
| `price_cents` | integer | null |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `billing_interval` | varchar | NOT NULL | `'year'` |  |
| `features` | text | null |  |  |
| `limits` | text | null |  |  |
| `is_featured` | tinyint(1) | NOT NULL | `'0'` |  |
| `is_active` | tinyint(1) | NOT NULL | `'1'` |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `cta_label` | varchar | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `price_minor` | integer | null |  |  |

Indexes: `(tier_slug)`; `UNIQUE (slug)`

### `membership_tiers`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `name` | varchar | NOT NULL |  |  |
| `audience` | varchar | NOT NULL |  |  |
| `icon` | varchar | NOT NULL |  |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `certificate_title` | varchar | null |  |  |
| `self_apply` | tinyint(1) | NOT NULL | `'1'` |  |
| `public_content` | text | null |  |  |

Indexes: `UNIQUE (slug)`

### `messages`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `conversation_id` | integer | NOT NULL |  | FK → conversations.id (cascade) |
| `sender_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `body` | text | NOT NULL |  |  |
| `read_at` | datetime | null |  |  |
| `reported_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `report_reason` | varchar | null |  |  |
| `reported_by` | integer | null |  | FK → users.id (set null) |
| `notified_at` | datetime | null |  |  |

Indexes: `(reported_by)`; `(sender_id)`; `(conversation_id, sender_id, read_at)`; `(conversation_id, id)`

### `metrics`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `value` | varchar | NOT NULL |  |  |
| `label` | varchar | NOT NULL |  |  |
| `icon` | varchar | NOT NULL |  |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (slug)`

### `migrations`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `migration` | varchar | NOT NULL |  |  |
| `batch` | integer | NOT NULL |  |  |

### `motion_events`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `motion_id` | integer | NOT NULL |  | FK → motions.id (cascade) |
| `user_id` | integer | null |  | FK → users.id (set null) |
| `event` | varchar | NOT NULL |  |  |
| `data` | text | null |  |  |
| `created_at` | datetime | NOT NULL | `CURRENT_TIMESTAMP` |  |

Indexes: `(user_id)`; `(motion_id)`; `(event)`

### `motions`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `title` | varchar | NOT NULL |  |  |
| `summary` | varchar | null |  |  |
| `body` | text | null |  |  |
| `kind` | varchar | NOT NULL | `'decision'` |  |
| `min_tier_rank` | integer | NOT NULL | `'1'` |  |
| `created_by` | integer | NOT NULL |  | FK → users.id (cascade) |
| `status` | varchar | NOT NULL | `'draft'` |  |
| `choices` | text | null |  |  |
| `quorum` | integer | NOT NULL | `'1'` |  |
| `pass_threshold` | numeric | NOT NULL | `'50'` |  |
| `anonymous` | tinyint(1) | NOT NULL | `'0'` |  |
| `opens_at` | datetime | null |  |  |
| `closes_at` | datetime | null |  |  |
| `closed_at` | datetime | null |  |  |
| `outcome` | varchar | null |  |  |
| `result` | text | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `weighted` | tinyint(1) | NOT NULL | `'0'` |  |
| `allow_change` | tinyint(1) | NOT NULL | `'1'` |  |
| `show_results` | varchar | NOT NULL | `'after_close'` |  |
| `published_at` | datetime | null |  |  |
| `notified_at` | datetime | null |  |  |
| `reminder_sent_at` | datetime | null |  |  |
| `closed_notified_at` | datetime | null |  |  |
| `cancelled_at` | datetime | null |  |  |
| `cancel_reason` | text | null |  |  |
| `votes_count` | integer | NOT NULL | `'0'` |  |

Indexes: `(created_by)`; `(status, closes_at)`; `(status)`

### `narratives`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `company` | varchar | NOT NULL |  |  |
| `tagline` | varchar | NOT NULL |  |  |
| `eyebrow` | varchar | NOT NULL |  |  |
| `headline` | text | NOT NULL |  |  |
| `accent_line` | varchar | NOT NULL |  |  |
| `intro` | text | NOT NULL |  |  |
| `primary_cta` | text | NOT NULL |  |  |
| `secondary_cta` | text | NOT NULL |  |  |
| `creed_title` | varchar | NOT NULL |  |  |
| `creed_body` | text | NOT NULL |  |  |
| `capabilities_eyebrow` | varchar | NOT NULL |  |  |
| `capabilities_heading` | varchar | NOT NULL |  |  |
| `sectors_heading` | varchar | NOT NULL |  |  |
| `reach_heading` | varchar | NOT NULL |  |  |
| `reach_body` | text | NOT NULL |  |  |
| `reach_cta` | text | NOT NULL |  |  |
| `engagement_heading` | varchar | NOT NULL |  |  |
| `closing_heading` | varchar | NOT NULL |  |  |
| `closing_support` | text | NOT NULL |  |  |
| `closing_cta` | text | NOT NULL |  |  |
| `navigation` | text | NOT NULL |  |  |
| `copyright` | varchar | NOT NULL |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

### `notifications`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | varchar | NOT NULL |  | PK |
| `type` | varchar | NOT NULL |  |  |
| `notifiable_type` | varchar | NOT NULL |  |  |
| `notifiable_id` | integer | NOT NULL |  |  |
| `data` | text | NOT NULL |  |  |
| `read_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(notifiable_type, notifiable_id)`; `UNIQUE (id)`

### `opportunities`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `member_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `company_id` | integer | null |  |  |
| `type` | varchar | NOT NULL |  |  |
| `title` | varchar | NOT NULL |  |  |
| `description` | text | NOT NULL |  |  |
| `sectors` | text | NOT NULL |  |  |
| `wanted_roles` | text | null |  |  |
| `region` | varchar | null |  |  |
| `value_min_minor` | integer | null |  |  |
| `value_max_minor` | integer | null |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `deadline` | date | null |  |  |
| `visibility` | varchar | NOT NULL | `'members'` |  |
| `status` | varchar | NOT NULL | `'open'` |  |
| `closed_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(company_id)`; `(deadline)`; `(status, created_at)`; `(member_id)`

### `opportunity_responses`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `opportunity_id` | integer | NOT NULL |  | FK → opportunities.id (cascade) |
| `responder_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `message` | text | NOT NULL |  |  |
| `status` | varchar | NOT NULL | `'pending'` |  |
| `match_score` | integer | null |  |  |
| `decided_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(created_at)`; `(responder_id)`; `(opportunity_id)`; `UNIQUE (opportunity_id, responder_id)`

### `outbox_events`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `seq` | integer | NOT NULL |  | PK |
| `id` | varchar | NOT NULL |  |  |
| `type` | varchar | NOT NULL |  |  |
| `version` | integer | NOT NULL | `'1'` |  |
| `aggregate_type` | varchar | NOT NULL |  |  |
| `aggregate_id` | varchar | NOT NULL |  |  |
| `actor_id` | varchar | null |  |  |
| `payload` | text | NOT NULL |  |  |
| `occurred_at` | datetime | NOT NULL |  |  |
| `published_at` | datetime | null |  |  |
| `attempts` | integer | NOT NULL | `'0'` |  |
| `failed_at` | datetime | null |  |  |
| `available_at` | datetime | null |  |  |
| `last_error` | text | null |  |  |

Indexes: `UNIQUE (id)`; `(aggregate_type, aggregate_id)`; `(published_at, failed_at, seq)`

### `partner_categories`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `icon` | varchar | NOT NULL |  |  |
| `title` | varchar | NOT NULL |  |  |
| `body` | text | NOT NULL |  |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (slug)`

### `password_reset_tokens`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `email` | varchar | NOT NULL |  | PK |
| `token` | varchar | NOT NULL |  |  |
| `created_at` | datetime | null |  |  |

Indexes: `UNIQUE (email)`

### `payment_attempts`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `intent_id` | varchar | NOT NULL |  | FK → payment_intents.id (cascade) |
| `operation` | varchar | NOT NULL |  |  |
| `success` | tinyint(1) | NOT NULL |  |  |
| `response` | text | null |  |  |
| `error` | varchar | null |  |  |
| `created_at` | datetime | NOT NULL | `CURRENT_TIMESTAMP` |  |

Indexes: `(intent_id)`

### `payment_intents`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | varchar | NOT NULL |  | PK |
| `purpose` | varchar | NOT NULL |  |  |
| `payable_type` | varchar | NOT NULL |  |  |
| `payable_id` | varchar | NOT NULL |  |  |
| `payer_user_id` | integer | null |  | FK → users.id (set null) |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `channel` | varchar | NOT NULL |  |  |
| `provider` | varchar | NOT NULL |  |  |
| `provider_reference` | varchar | null |  |  |
| `provider_transaction_id` | varchar | null |  |  |
| `msisdn_masked` | varchar | NOT NULL |  |  |
| `msisdn_hash` | varchar | NOT NULL |  |  |
| `status` | varchar | NOT NULL | `'pending'` |  |
| `idempotency_key` | varchar | NOT NULL |  |  |
| `description` | varchar | NOT NULL | `''` |  |
| `notification_secret` | text | null |  |  |
| `redirect_url` | text | null |  |  |
| `failure_reason` | varchar | null |  |  |
| `expires_at` | datetime | null |  |  |
| `succeeded_at` | datetime | null |  |  |
| `refunded_at` | datetime | null |  |  |
| `refunded_amount_minor` | integer | null |  |  |
| `recorded_by` | integer | null |  | FK → users.id (set null) |
| `manual_reason` | varchar | null |  |  |
| `attachment_path` | varchar | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `duplicate_of` | varchar | null |  |  |

Indexes: `UNIQUE (payable_type, payable_id)`; `UNIQUE (idempotency_key)`; `(created_at)`; `(msisdn_hash)`; `(provider, provider_reference)`; `(status, expires_at)`; `(payable_type, payable_id)`; `(recorded_by)`; `(payer_user_id)`; `UNIQUE (id)`

### `payment_status_history`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `intent_id` | varchar | NOT NULL |  | FK → payment_intents.id (cascade) |
| `from_status` | varchar | null |  |  |
| `to_status` | varchar | NOT NULL |  |  |
| `reason` | varchar | null |  |  |
| `actor_id` | varchar | null |  |  |
| `created_at` | datetime | NOT NULL | `CURRENT_TIMESTAMP` |  |

Indexes: `(intent_id)`

### `payment_webhook_receipts`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `provider` | varchar | NOT NULL |  |  |
| `event_id` | varchar | NOT NULL |  |  |
| `intent_id` | varchar | null |  | FK → payment_intents.id (set null) |
| `signature_valid` | tinyint(1) | NOT NULL |  |  |
| `payload` | text | NOT NULL |  |  |
| `ip` | varchar | null |  |  |
| `processed_at` | datetime | null |  |  |
| `created_at` | datetime | NOT NULL | `CURRENT_TIMESTAMP` |  |

Indexes: `(intent_id)`; `UNIQUE (provider, event_id)`

### `personal_access_tokens`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `tokenable_type` | varchar | NOT NULL |  |  |
| `tokenable_id` | integer | NOT NULL |  |  |
| `name` | text | NOT NULL |  |  |
| `token` | varchar | NOT NULL |  |  |
| `abilities` | text | null |  |  |
| `last_used_at` | datetime | null |  |  |
| `expires_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(expires_at)`; `UNIQUE (token)`; `(tokenable_type, tokenable_id)`

### `petition_certificates`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `petition_id` | integer | NOT NULL |  | FK → petitions.id (cascade) |
| `signature_id` | integer | null |  | FK → petition_signatures.id (set null) |
| `kind` | varchar | NOT NULL |  |  |
| `serial` | varchar | null |  |  |
| `verify_token` | varchar | NOT NULL |  |  |
| `content_hash` | varchar | NOT NULL |  |  |
| `pdf_path` | varchar | null |  |  |
| `pdf_sha256` | varchar | null |  |  |
| `signature` | varchar | null |  |  |
| `signatures_count` | integer | NOT NULL | `'0'` |  |
| `issued_at` | datetime | NOT NULL |  |  |
| `revoked_at` | datetime | null |  |  |
| `revoked_reason` | varchar | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (verify_token)`; `UNIQUE (serial)`; `UNIQUE (signature_id)`; `(petition_id, kind)`

### `petition_history`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `petition_id` | integer | NOT NULL |  | FK → petitions.id (cascade) |
| `actor_id` | integer | null |  | FK → users.id (set null) |
| `action` | varchar | NOT NULL |  |  |
| `note` | varchar | null |  |  |
| `created_at` | datetime | NOT NULL | `CURRENT_TIMESTAMP` |  |

Indexes: `(actor_id)`; `(petition_id)`

### `petition_signatures`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `petition_id` | integer | NOT NULL |  | FK → petitions.id (cascade) |
| `user_id` | integer | NOT NULL |  | FK → users.id (restrict) |
| `company_id` | integer | null |  |  |
| `signer_name` | varchar | NOT NULL |  |  |
| `signer_role` | varchar | null |  |  |
| `comment` | varchar | null |  |  |
| `ip_hash` | varchar | null |  |  |
| `signed_at` | datetime | NOT NULL |  |  |
| `revoked_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(company_id)`; `(user_id)`; `UNIQUE (petition_id, user_id)`

### `petitions`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `title` | varchar | NOT NULL |  |  |
| `summary` | varchar | NOT NULL |  |  |
| `demands` | text | NOT NULL |  |  |
| `target_authority` | varchar | NOT NULL |  |  |
| `category` | varchar | null |  |  |
| `created_by` | integer | NOT NULL |  | FK → users.id (restrict) |
| `company_id` | integer | null |  |  |
| `status` | varchar | NOT NULL | `'draft'` |  |
| `outcome` | varchar | null |  |  |
| `signature_goal` | integer | NOT NULL |  |  |
| `signatures_count` | integer | NOT NULL | `'0'` |  |
| `closes_at` | datetime | NOT NULL |  |  |
| `opened_at` | datetime | null |  |  |
| `closed_at` | datetime | null |  |  |
| `delivered_at` | datetime | null |  |  |
| `delivery_note` | text | null |  |  |
| `moderation_note` | varchar | null |  |  |
| `moderated_by` | integer | null |  | FK → users.id (set null) |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(company_id)`; `(category)`; `UNIQUE (slug)`; `(status, closes_at)`; `(moderated_by)`; `(created_by)`

### `pillars`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `title` | varchar | NOT NULL |  |  |
| `qualifier` | varchar | NOT NULL |  |  |
| `icon` | varchar | NOT NULL |  |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (slug)`

### `plan_change_requests`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `from_plan_id` | integer | null |  | FK → membership_plans.id (set null) |
| `to_plan_id` | integer | NOT NULL |  | FK → membership_plans.id (cascade) |
| `status` | varchar | NOT NULL | `'pending'` |  |
| `note` | text | null |  |  |
| `reviewed_by` | integer | null |  | FK → users.id (set null) |
| `reviewed_at` | datetime | null |  |  |
| `response_note` | text | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `amount_cents` | integer | null |  |  |
| `applied_at` | datetime | null |  |  |

Indexes: `(reviewed_by)`; `(to_plan_id)`; `(from_plan_id)`; `UNIQUE (user_id)`; `(status)`

### `plan_subscriptions`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `plan_id` | integer | NOT NULL |  | FK → membership_plans.id (cascade) |
| `plan_change_request_id` | integer | null |  | FK → plan_change_requests.id (set null) |
| `status` | varchar | NOT NULL | `'pending'` |  |
| `period_start` | date | null |  |  |
| `period_end` | date | null |  |  |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `last_intent_id` | varchar | null |  |  |
| `activated_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(last_intent_id)`; `(plan_change_request_id)`; `(plan_id)`; `(status, period_end)`; `(user_id, status)`

### `portfolio_engagements`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `sector` | varchar | NOT NULL |  |  |
| `title` | varchar | NOT NULL |  |  |
| `summary` | text | NOT NULL |  |  |
| `outcome` | varchar | NOT NULL |  |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (slug)`

### `print_requests`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `document` | varchar | NOT NULL |  |  |
| `document_ref` | varchar | null |  |  |
| `fee_code` | varchar | NOT NULL |  |  |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `status` | varchar | NOT NULL | `'pending_payment'` |  |
| `delivery_method` | varchar | NOT NULL | `'pickup'` |  |
| `delivery_address` | varchar | null |  |  |
| `delivery_phone` | varchar | null |  |  |
| `intent_id` | varchar | null |  |  |
| `card_path` | varchar | null |  |  |
| `paid_at` | datetime | null |  |  |
| `cancel_reason` | varchar | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(intent_id)`; `(status, created_at)`; `(user_id)`

### `processed_events`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `event_id` | varchar | NOT NULL |  |  |
| `listener` | varchar | NOT NULL |  |  |
| `processed_at` | datetime | NOT NULL |  |  |

Indexes: `UNIQUE (event_id, listener)`

### `programme_files`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `project_id` | integer | NOT NULL |  | FK → projects.id (cascade) |
| `kind` | varchar | NOT NULL |  |  |
| `title` | varchar | null |  |  |
| `disk` | varchar | null |  |  |
| `path` | varchar | null |  |  |
| `original_name` | varchar | null |  |  |
| `mime` | varchar | null |  |  |
| `size` | integer | null |  |  |
| `partner_url` | varchar | null |  |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(project_id, kind, position)`

### `project_beneficiaries`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `project_id` | integer | NOT NULL |  | FK → projects.id (cascade) |
| `name` | varchar | NOT NULL |  |  |
| `company_id` | integer | null |  |  |
| `region` | varchar | null |  |  |
| `consent_public` | tinyint(1) | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(company_id)`; `(project_id)`

### `project_beneficiary_reports`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `project_id` | integer | NOT NULL |  | FK → projects.id (cascade) |
| `category` | varchar | NOT NULL |  |  |
| `label` | varchar | NOT NULL | `''` |  |
| `planned` | integer | NOT NULL | `'0'` |  |
| `actual` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(project_id)`; `UNIQUE (project_id, category, label)`

### `project_contributions`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `project_id` | integer | NOT NULL |  | FK → projects.id (restrict) |
| `intent_id` | varchar | null |  |  |
| `member_id` | integer | null |  | FK → users.id (set null) |
| `display_name` | varchar | null |  |  |
| `is_anonymous` | tinyint(1) | NOT NULL | `'1'` |  |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `source` | varchar | NOT NULL | `'online'` |  |
| `status` | varchar | NOT NULL | `'pending'` |  |
| `confirmed_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (intent_id)`; `(member_id)`; `(project_id, status)`

### `project_expenses`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `project_id` | integer | NOT NULL |  | FK → projects.id (restrict) |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `category` | varchar | NOT NULL |  |  |
| `supplier` | varchar | null |  |  |
| `description` | varchar | NOT NULL |  |  |
| `spent_on` | date | NOT NULL |  |  |
| `receipt_path` | varchar | null |  |  |
| `status` | varchar | NOT NULL | `'recorded'` |  |
| `recorded_by` | integer | NOT NULL |  | FK → users.id (restrict) |
| `approved_by` | integer | null |  | FK → users.id (set null) |
| `recorded_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(approved_by)`; `(recorded_by)`; `(project_id, status)`

### `project_history`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `project_id` | integer | NOT NULL |  | FK → projects.id (cascade) |
| `actor_id` | integer | null |  | FK → users.id (set null) |
| `action` | varchar | NOT NULL |  |  |
| `details` | text | null |  |  |
| `created_at` | datetime | null |  |  |

Indexes: `(actor_id)`; `(project_id)`

### `project_kpi_readings`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `project_kpi_id` | integer | NOT NULL |  | FK → project_kpis.id (cascade) |
| `value` | numeric | NOT NULL |  |  |
| `as_of` | date | NOT NULL |  |  |
| `recorded_by` | integer | null |  | FK → users.id (set null) |
| `created_at` | datetime | null |  |  |

Indexes: `(recorded_by)`; `(project_kpi_id)`

### `project_kpis`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `project_id` | integer | NOT NULL |  | FK → projects.id (cascade) |
| `name` | varchar | NOT NULL |  |  |
| `unit` | varchar | NOT NULL | `''` |  |
| `baseline` | numeric | NOT NULL | `'0'` |  |
| `target` | numeric | NOT NULL |  |  |
| `current` | numeric | NOT NULL | `'0'` |  |
| `as_of` | date | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(project_id)`

### `project_milestones`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `project_id` | integer | NOT NULL |  | FK → projects.id (cascade) |
| `title` | varchar | NOT NULL |  |  |
| `due_date` | date | null |  |  |
| `completed_at` | datetime | null |  |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(project_id)`

### `project_update_attachments`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `project_update_id` | integer | NOT NULL |  | FK → project_updates.id (cascade) |
| `path` | varchar | NOT NULL |  |  |
| `original_name` | varchar | NOT NULL |  |  |
| `mime` | varchar | NOT NULL |  |  |
| `size` | integer | NOT NULL |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(project_update_id)`

### `project_updates`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `project_id` | integer | NOT NULL |  | FK → projects.id (cascade) |
| `title` | varchar | NOT NULL |  |  |
| `body` | text | NOT NULL |  |  |
| `author_id` | integer | null |  | FK → users.id (set null) |
| `published_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(author_id)`; `(project_id)`

### `projects`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `icon` | varchar | NOT NULL |  |  |
| `title` | varchar | NOT NULL |  |  |
| `sector` | varchar | NOT NULL |  |  |
| `body` | text | NOT NULL |  |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `status` | varchar | NOT NULL | `'draft'` |  |
| `funding_goal_minor` | integer | null |  |  |
| `raised_minor` | integer | NOT NULL | `'0'` |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `start_date` | date | null |  |  |
| `end_date` | date | null |  |  |
| `region` | varchar | null |  |  |
| `summary` | text | null |  |  |
| `is_public` | tinyint(1) | NOT NULL | `'0'` |  |
| `tagline` | varchar | null |  |  |
| `features` | text | null |  |  |
| `objectives` | text | null |  |  |
| `activities` | text | null |  |  |
| `partners` | text | null |  |  |
| `video_url` | varchar | null |  |  |
| `video_poster` | varchar | null |  |  |
| `brochure_path` | varchar | null |  |  |
| `launch_date` | date | null |  |  |
| `duration` | varchar | null |  |  |
| `zone` | varchar | null |  |  |
| `target_audience` | varchar | null |  |  |
| `contact_email` | varchar | null |  |  |
| `faq` | text | null |  |  |
| `documents` | text | null |  |  |

Indexes: `(is_public)`; `(status)`; `UNIQUE (slug)`

### `proposal_comment_reports`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `comment_id` | integer | NOT NULL |  | FK → proposal_comments.id (cascade) |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `reason` | varchar | null |  |  |
| `created_at` | datetime | null |  |  |

Indexes: `(user_id)`; `UNIQUE (comment_id, user_id)`

### `proposal_comments`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `proposal_id` | integer | NOT NULL |  | FK → proposals.id (cascade) |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `parent_id` | integer | null |  | FK → proposal_comments.id (cascade) |
| `body` | text | NOT NULL |  |  |
| `reports_count` | integer | NOT NULL | `'0'` |  |
| `hidden_at` | datetime | null |  |  |
| `hidden_by` | integer | null |  | FK → users.id (set null) |
| `hidden_reason` | varchar | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(hidden_by)`; `(parent_id)`; `(user_id)`; `(proposal_id, id)`

### `proposal_events`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `proposal_id` | integer | NOT NULL |  | FK → proposals.id (cascade) |
| `actor_id` | integer | null |  | FK → users.id (set null) |
| `action` | varchar | NOT NULL |  |  |
| `note` | text | null |  |  |
| `created_at` | datetime | null |  |  |

Indexes: `(actor_id)`; `(proposal_id, id)`

### `proposal_supports`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `proposal_id` | integer | NOT NULL |  | FK → proposals.id (cascade) |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `company_id` | integer | null |  |  |
| `created_at` | datetime | null |  |  |

Indexes: `(company_id)`; `(user_id)`; `UNIQUE (proposal_id, user_id)`

### `proposals`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `author_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `company_id` | integer | null |  |  |
| `title` | varchar | NOT NULL |  |  |
| `problem` | text | NOT NULL |  |  |
| `proposed_change` | text | NOT NULL |  |  |
| `rationale` | text | null |  |  |
| `category` | varchar | NOT NULL |  |  |
| `sector` | varchar | null |  |  |
| `attachments` | text | null |  |  |
| `status` | varchar | NOT NULL | `'draft'` |  |
| `supporters_count` | integer | NOT NULL | `'0'` |  |
| `reviewer_id` | integer | null |  | FK → users.id (set null) |
| `review_note` | text | null |  |  |
| `motion_id` | integer | null |  | FK → motions.id (set null) |
| `submitted_at` | datetime | null |  |  |
| `reviewed_at` | datetime | null |  |  |
| `promoted_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(company_id)`; `(category, id)`; `(status, id)`; `(motion_id)`; `(reviewer_id)`; `(author_id)`

### `public_statistics`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `key` | varchar | NOT NULL |  | PK |
| `mode` | varchar | NOT NULL | `'live'` |  |
| `value` | varchar | null |  |  |
| `as_of` | date | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (key)`

### `reconciliation_exceptions`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `intent_id` | varchar | null |  | FK → payment_intents.id (set null) |
| `provider` | varchar | NOT NULL |  |  |
| `kind` | varchar | NOT NULL |  |  |
| `details` | text | null |  |  |
| `status` | varchar | NOT NULL | `'open'` |  |
| `resolved_by` | integer | null |  | FK → users.id (set null) |
| `resolution_note` | varchar | null |  |  |
| `resolved_at` | datetime | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(status, created_at)`; `(resolved_by)`; `(intent_id)`

### `registration_invoices`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `number` | varchar | NOT NULL |  |  |
| `application_reference` | varchar | NOT NULL |  |  |
| `user_id` | integer | null |  | FK → users.id (set null) |
| `email` | varchar | NOT NULL |  |  |
| `tier_slug` | varchar | NOT NULL |  |  |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `status` | varchar | NOT NULL | `'issued'` |  |
| `issued_at` | datetime | NOT NULL |  |  |
| `paid_at` | datetime | null |  |  |
| `intent_id` | varchar | null |  |  |
| `waived_by` | integer | null |  | FK → users.id (set null) |
| `waived_reason` | varchar | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(intent_id)`; `(email)`; `UNIQUE (application_reference)`; `UNIQUE (number)`; `(waived_by)`; `(status, issued_at)`; `(user_id)`

### `revenue_allocations`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `source_event_id` | varchar | NOT NULL |  |  |
| `kind` | varchar | NOT NULL |  |  |
| `intent_id` | varchar | NOT NULL |  |  |
| `purpose` | varchar | NOT NULL |  |  |
| `channel` | varchar | NOT NULL |  |  |
| `provider` | varchar | null |  |  |
| `beneficiary_id` | integer | NOT NULL |  | FK → revenue_beneficiaries.id |
| `rule_id` | integer | null |  | FK → revenue_split_rules.id |
| `percent_bp` | integer | NOT NULL |  |  |
| `gross_minor` | integer | NOT NULL |  |  |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL |  |  |
| `occurred_on` | date | NOT NULL |  |  |
| `member_id` | integer | null |  |  |
| `unmapped` | tinyint(1) | NOT NULL | `'0'` |  |
| `ledger_entry_id` | integer | null |  |  |
| `created_at` | datetime | null |  |  |

Indexes: `(ledger_entry_id)`; `(member_id)`; `(occurred_on)`; `(rule_id)`; `(beneficiary_id, occurred_on)`; `(intent_id)`; `UNIQUE (source_event_id, beneficiary_id)`

### `revenue_beneficiaries`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `code` | varchar | NOT NULL |  |  |
| `name` | varchar | NOT NULL |  |  |
| `is_residual` | tinyint(1) | NOT NULL | `'0'` |  |
| `payable_account` | varchar | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (code)`

### `revenue_settlements`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `beneficiary_id` | integer | NOT NULL |  | FK → revenue_beneficiaries.id |
| `amount_minor` | integer | NOT NULL |  |  |
| `currency` | varchar | NOT NULL |  |  |
| `settled_on` | date | NOT NULL |  |  |
| `reference` | varchar | NOT NULL |  |  |
| `method` | varchar | NOT NULL |  |  |
| `proof_path` | varchar | null |  |  |
| `proof_name` | varchar | null |  |  |
| `notes` | varchar | null |  |  |
| `recorded_by` | integer | null |  |  |
| `ledger_entry_id` | integer | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(ledger_entry_id)`; `(recorded_by)`; `(beneficiary_id, settled_on)`

### `revenue_share_audit`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `action` | varchar | NOT NULL |  |  |
| `subject_type` | varchar | NOT NULL |  |  |
| `subject_id` | varchar | NOT NULL |  |  |
| `actor_id` | integer | null |  |  |
| `data` | text | null |  |  |
| `created_at` | datetime | null |  |  |

Indexes: `(actor_id)`; `(subject_type, subject_id)`

### `revenue_share_operators`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `beneficiary_id` | integer | NOT NULL |  | FK → revenue_beneficiaries.id |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (user_id)`; `(beneficiary_id)`

### `revenue_split_rule_shares`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `rule_id` | integer | NOT NULL |  | FK → revenue_split_rules.id (cascade) |
| `beneficiary_id` | integer | NOT NULL |  | FK → revenue_beneficiaries.id |
| `percent_bp` | integer | NOT NULL |  |  |

Indexes: `(beneficiary_id)`; `UNIQUE (rule_id, beneficiary_id)`

### `revenue_split_rules`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `purpose` | varchar | NOT NULL |  |  |
| `effective_from` | date | NOT NULL |  |  |
| `reason` | varchar | null |  |  |
| `created_by` | integer | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(created_by)`; `UNIQUE (purpose, effective_from)`

### `sectors`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `name` | varchar | NOT NULL |  |  |
| `summary` | text | NOT NULL |  |  |
| `motif` | varchar | NOT NULL |  |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (slug)`

### `sessions`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | varchar | NOT NULL |  | PK |
| `user_id` | integer | null |  |  |
| `ip_address` | varchar | null |  |  |
| `user_agent` | text | null |  |  |
| `payload` | text | NOT NULL |  |  |
| `last_activity` | integer | NOT NULL |  |  |

Indexes: `(last_activity)`; `(user_id)`; `UNIQUE (id)`

### `site_settings`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `site_name` | varchar | NOT NULL |  |  |
| `site_tagline` | varchar | NOT NULL |  |  |
| `contact_email` | varchar | NOT NULL |  |  |
| `contact_phone` | varchar | null |  |  |
| `social_links` | text | NOT NULL |  |  |
| `footer_note` | varchar | null |  |  |
| `meta_title` | varchar | NOT NULL |  |  |
| `meta_description` | text | NOT NULL |  |  |
| `og_image_url` | varchar | null |  |  |
| `twitter_handle` | varchar | null |  |  |
| `maintenance_mode` | tinyint(1) | NOT NULL | `'0'` |  |
| `maintenance_message` | text | null |  |  |
| `public_registration_enabled` | tinyint(1) | NOT NULL | `'1'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `gear_animation_enabled` | tinyint(1) | NOT NULL | `'1'` |  |
| `network_animation_enabled` | tinyint(1) | NOT NULL | `'1'` |  |
| `blocks_animation_enabled` | tinyint(1) | NOT NULL | `'1'` |  |
| `globe_atlas_enabled` | tinyint(1) | NOT NULL | `'1'` |  |
| `proposal_support_threshold` | integer | null |  |  |
| `contact_address` | varchar | null |  |  |

### `team_members`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `slug` | varchar | NOT NULL |  |  |
| `name` | varchar | NOT NULL |  |  |
| `title` | varchar | NOT NULL |  |  |
| `background` | text | NOT NULL |  |  |
| `icon` | varchar | null |  |  |
| `has_portrait` | tinyint(1) | NOT NULL | `'0'` |  |
| `position` | integer | NOT NULL | `'0'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (slug)`

### `tier_fees`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `tier_slug` | varchar | NOT NULL |  |  |
| `registration_fee_minor` | integer | NOT NULL | `'0'` |  |
| `currency` | varchar | NOT NULL | `'XAF'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `UNIQUE (tier_slug)`

### `users`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `name` | varchar | NOT NULL |  |  |
| `email` | varchar | NOT NULL |  |  |
| `email_verified_at` | datetime | null |  |  |
| `password` | varchar | NOT NULL |  |  |
| `remember_token` | varchar | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |
| `is_admin` | tinyint(1) | NOT NULL | `'0'` |  |
| `two_factor_secret` | text | null |  |  |
| `two_factor_confirmed_at` | datetime | null |  |  |
| `two_factor_recovery_codes` | text | null |  |  |
| `two_factor_last_step` | integer | null |  |  |
| `is_finance` | tinyint(1) | NOT NULL | `'0'` |  |
| `locale` | varchar | null |  |  |

Indexes: `UNIQUE (email)`

### `verification_events`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `kind` | varchar | NOT NULL |  |  |
| `verification_id` | integer | NOT NULL |  |  |
| `actor_id` | integer | null |  | FK → users.id (set null) |
| `event` | varchar | NOT NULL |  |  |
| `note` | text | null |  |  |
| `meta` | text | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(actor_id)`; `(kind, verification_id)`

### `votes`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `motion_id` | integer | NOT NULL |  | FK → motions.id (cascade) |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `choice` | varchar | NOT NULL |  |  |
| `weight` | integer | NOT NULL | `'1'` |  |
| `comment` | text | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(motion_id, choice)`; `(user_id)`; `UNIQUE (motion_id, user_id)`

### `webhook_deliveries`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `webhook_endpoint_id` | integer | NOT NULL |  | FK → webhook_endpoints.id (cascade) |
| `event_uuid` | varchar | NOT NULL |  |  |
| `event_type` | varchar | NOT NULL |  |  |
| `payload` | text | NOT NULL |  |  |
| `status` | varchar | NOT NULL | `'pending'` |  |
| `attempts` | integer | NOT NULL | `'0'` |  |
| `next_attempt_at` | datetime | null |  |  |
| `last_attempt_at` | datetime | null |  |  |
| `delivered_at` | datetime | null |  |  |
| `last_status_code` | integer | null |  |  |
| `last_latency_ms` | integer | null |  |  |
| `last_error` | varchar | null |  |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(status, next_attempt_at)`; `UNIQUE (webhook_endpoint_id, event_uuid)`

### `webhook_endpoints`

| Column | Type | Null | Default | Key / Reference |
|---|---|---|---|---|
| `id` | integer | NOT NULL |  | PK |
| `user_id` | integer | NOT NULL |  | FK → users.id (cascade) |
| `url` | varchar | NOT NULL |  |  |
| `description` | varchar | null |  |  |
| `secret` | text | NOT NULL |  |  |
| `events` | text | NOT NULL |  |  |
| `active` | tinyint(1) | NOT NULL | `'1'` |  |
| `created_at` | datetime | null |  |  |
| `updated_at` | datetime | null |  |  |

Indexes: `(user_id, active)`

