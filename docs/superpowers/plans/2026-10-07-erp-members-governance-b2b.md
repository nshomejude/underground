# ERP gap plan: member companies, governance and petitions, benefits, B2B matchmaking

Date: 2026-10-07 · Scope: research and plan only. No application code was changed.

## Answer to the client

No. Today FECAPME is a **membership + networking + voting platform**, not a federation ERP. The building blocks are solid: DDD bounded contexts under `src/`, a command bus with an outbox, `/api/v1` with scopes and webhooks, and certificates with QR verification. But the platform models **people (users)**, not **companies**. Dues, benefits, petitions and deal tracking do not exist.

## 1. Gap analysis

| Area | Capability | Status | Evidence |
|---|---|---|---|
| Members | Company profile | PARTIAL | Company fields are spread across `member_profiles` (`organisation_name/role/size/website`, migration `2026_10_03_100001`) and `company_verifications` (`company_name`, `registration_number`, `tax_id_last4`, `registered_address`, `incorporation_date`; `2026_10_03_100003`). Both are keyed by `user_id`. There is no `companies` aggregate. |
| Members | Sectors | PARTIAL | `sectors` table (`2026_08_30_000002`, `src/Domain/Content/Entities/Sector.php`) is marketing content. Member sectors are free JSON on `member_profiles.sectors` and `company_verifications.sectors`, with no foreign key. |
| Members | Products/services | PARTIAL | `member_profiles.services`, `portfolio` and `offering_summary` are JSON or text. There is no catalogue entity, and no category, HS code or price fields. |
| Members | Plans/subscriptions | PARTIAL | `membership_tiers`, `membership_plans` and `plan_change_requests` (`2026_10_03_100007`, `2026_10_03_300010`), `src/Application/Plans/PlanCatalog.php`, `app/Http/Controllers/Admin/MembershipPlanAdminController.php`, `PlanRequestAdminController.php`. These cover a plan catalogue and change requests only. |
| Members | Dues status / invoices / payments | MISSING | No dues, invoice or payment tables. The only grep hits for "dues" are view copy. |
| Members | Leadership / key people | MISSING | `team_members` is the federation's own staff (Content context). There are no company contacts. |
| Members | Documents | PARTIAL | `company_verifications.documents` is JSON tied to the KYC workflow (`src/Application/Verification`). There is no general document vault with types or expiry. |
| Members | Branches | MISSING | None. |
| Members | Admin company management | PARTIAL | `Admin/UserAdminController` (list and toggle-admin), `ApplicationReviewController` and verification review. There is no company CRM screen. |
| Governance | Voting | EXISTS | `motions` and `votes` (`2026_10_03_100006`, `200040`, `200041`), `CastVoteHandler`, `TallyCalculator`, `VotingPolicy`, `MotionFinaliser`, the `VoteCast`/`MotionClosed` events via the outbox, `routes/voting.php`, and `POST /api/v1/motions/{id}/votes` (`routes/api_governance.php`). |
| Governance | Member proposals | PARTIAL | Members can draft and publish motions (`routes/voting.php` `votes.create/store/publish`, `UpdateMotion`, `MotionPolicy`). There is no proposal or suggestion stage (submit, then committee review, then promote to motion), no co-sponsors or support threshold, no discussion and no policy-change category. |
| Governance | Petitions | MISSING | No petition table, routes or views. |
| Governance | Petition certificates | MISSING (pattern exists) | `membership_certificates` (`2026_10_02_000003`: `serial`, `verify_token`, `revoked_at`), `app/Services/CertificateService.php`, `app/Http/Controllers/VerifyController.php` at `/verify/{token}`, `AccountCertificateController`, and `chillerlan/php-qrcode` in `composer.json`. Certificates are printable HTML. There is no PDF library and no cryptographic signature. |
| Benefits | Catalogue / partner offers | MISSING | `partner_categories` (`2026_08_30_000014`) is static marketing content (icon, title, body). |
| Benefits | Tier eligibility | MISSING (primitive exists) | `membership_plans.features/limits` JSON and tier rank (`MatchRanker::rankOf`, `motions.min_tier_rank`). |
| Benefits | Redemption tracking | MISSING | None. |
| B2B | Matchmaking | EXISTS | `src/Domain/Network/Matching/MatchScorer.php`, `MatchProfile.php`, `src/Application/Network/Support/MatchRanker.php`, `GetMatchesHandler`, `/network/matches`, and `/api/v1/directory/matches`. `connections` stores `kind`, `topic`, `shared_sectors` and `match_score`. |
| B2B | Request then connection | EXISTS | `RequestConnectionHandler`, respond/withdraw/remove/block (`routes/network.php`), and the `MemberBlocked`/`MemberUnblocked` events. |
| B2B | Deals / opportunities | MISSING | Nothing exists after "connected". |
| B2B | Matchmaking analytics | MISSING | `Admin/NetworkAdminController` lists connections. There is no funnel, impression logging, acceptance rate by score band or deal conversion. |

## 2. Conventions to reuse

- Each new bounded context gets `src/Domain/<Ctx>` (entities, value objects, policies, events), `src/Application/<Ctx>/{Commands,Queries}` (command plus handler pairs dispatched through the bus) and `src/Infrastructure/<Ctx>` (Eloquent models, repositories, service provider).
- Write the outbox inside the handler transaction, the same way `CastVoteHandler` and `MotionFinaliser` do. Declare webhook-eligible events in `src/Infrastructure/ApiProduct/Webhooks/EventEntitlement.php`.
- Web routes go in their own `routes/<ctx>.php` file. Admin routes use `['auth','admin','two-factor.admin']`. Member routes use `['auth','member.approved']`.
- API routes go in `routes/api_<ctx>.php` with `api.key`, `throttle:api-tier`, `api.meter` and `api.scope:<x>:read|write`.
- Certificates generalise `CertificateService`: serial, `verify_token`, revocation, QR to `/verify/{token}`.
- Tests are Pest feature tests per route plus unit tests for domain services.

---

## 3. Sub-project A: Member Company Registry (new context `Companies`)

**Goal:** make the company the unit of membership. Users become a company's people.

### Domain model
- `Company`: id, slug, legal_name, trading_name, registration_number (RCCM), tax_id (NIU, stored encrypted with a last4 shadow), legal_form, incorporation_date, size_band, employees_count, turnover_band, region, city, address, website, phone, email, logo_path, description, status (`prospect|active|suspended|lapsed|exited`), joined_at, primary_user_id, company_verification_id, timestamps, soft deletes.
- `CompanySector` (pivot): company_id, sector_id (FK to `sectors`), is_primary.
- `CompanyOffering`: company_id, kind (`product|service`), name, description, category, hs_code nullable, unit, price_from nullable, currency, is_export, image_path, position, is_published.
- `CompanyPerson`: company_id, user_id nullable, full_name, role (`ceo|director|finance|delegate|contact`), title, email, phone, is_primary_contact, is_voting_delegate, started_at, ended_at.
- `CompanyBranch`: company_id, name, region, city, address, phone, is_headquarters, employees_count.
- `CompanyDocument`: company_id, type (`rccm|niu|statutes|tax_clearance|cnps|other`), path (private disk), original_name, issued_at, expires_at, status (`pending|accepted|rejected`), reviewed_by, reviewed_at.
- Value objects: `CompanyStatus`, `PersonRole`, `DocumentType`.
- Policy: `CompanyAccessPolicy`. The company's primary user and delegates can edit. Admins can do everything.

### Migrations
`companies`, `company_sector`, `company_offerings`, `company_people`, `company_branches`, `company_documents`. Add a nullable `company_id` FK to `member_profiles`, `membership_applications`, `plan_change_requests` and `connections`.

A console command `companies:backfill` must be idempotent. It creates one company per approved application or verified `company_verifications` row, maps JSON sectors to `sectors.slug` (unmatched values go to a `legacy_sectors` JSON column), and links the user as primary person.

### Commands / queries
- Commands: `RegisterCompany`, `UpdateCompanyProfile`, `SetCompanySectors`, `UpsertOffering`/`RemoveOffering`, `AddPerson`/`UpdatePerson`/`EndPersonRole`, `UpsertBranch`/`RemoveBranch`, `UploadCompanyDocument`, `ReviewCompanyDocument`, `ChangeCompanyStatus`.
- Queries: `ListCompaniesAdmin` (filters: sector, region, status, plan, dues standing, expiring docs), `GetCompany`, `ExportCompanies` (CSV), `GetMyCompany`.

### Routes / pages
- Admin `/admin/companies` (index with filters and export) and `/admin/companies/{id}` (tabs: profile, sectors, offerings, people, branches, documents, plan and dues, activity timeline from the outbox).
- Member `/account/company` with the same tabs. Offerings are shown on `/network/{slug}`.
- API: `GET/PATCH /api/v1/company`, `GET /api/v1/companies` (`companies:read`), and offerings CRUD (`companies:write`).

### Events
`CompanyRegistered`, `CompanyProfileUpdated`, `CompanyStatusChanged`, `CompanyPersonChanged`, `CompanyDocumentExpiring` (scheduled daily).

### Tests
Backfill idempotency and sector mapping, the policy matrix, admin filters and CSV, the expiry scheduler, API scopes, and the directory still rendering for users without a company.

**Effort:** 12 tasks.

---

## 4. Sub-project B: Dues and Subscriptions (extend `Plans`)

### Domain model
- `Subscription`: company_id, plan_id, status (`trialing|active|grace|lapsed|cancelled`), period_start, period_end, grace_until, auto_renew, cancelled_at.
- `DuesInvoice`: subscription_id, company_id, number (unique, `FEC-2026-000123`), period_start/end, amount_cents, currency (XAF; plans currently default to USD, so this needs reconciling), status (`draft|issued|partially_paid|paid|void|overdue`), issued_at, due_at.
- `DuesPayment`: invoice_id, amount_cents, method (`bank|mobile_money|cash|cheque`), reference, received_at, recorded_by, evidence_path.
- Domain service `DuesStandingResolver` maps a company to `good_standing|due|overdue|lapsed`. Voting eligibility, petitions, benefits and the directory badge consume it.

### Migrations
`subscriptions`, `dues_invoices`, `dues_payments`.

### Commands / queries
- Commands: `StartSubscription` (fires when an application is approved and when a plan change is approved; hooks into `ApproveMembershipApplication` and `PlanRequestAdminController`), `IssueDuesInvoice`, `RecordPayment`, `VoidInvoice`, and the scheduled `RenewSubscriptions` and `MarkOverdue`.
- Queries: `DuesLedger`, `ArrearsReport`, `MyDues`.
- Online payment gateways are out of scope. Payments are recorded manually by an admin.

### Routes / pages
Admin `/admin/dues` (arrears dashboard, invoices, record payment), a dues tab on the company page, member `/account/dues` (invoices and printable receipts), and `GET /api/v1/dues` (`dues:read`).

### Events
`SubscriptionStarted`, `SubscriptionRenewed`, `SubscriptionLapsed`, `DuesInvoiceIssued`, `DuesPaymentRecorded`, `DuesOverdue`.

### Tests
The standing resolver state table, renewal and overdue schedulers with frozen time, invoice numbering under concurrency, and partial payments.

**Effort:** 8 tasks. **Depends on A.**

---

## 5. Sub-project C: Governance proposals and petitions (extend `Governance`)

### C1. Policy proposals (the "suggest" step before a vote)
- `Proposal`: company_id nullable, author_user_id, title, problem, proposed_change, category (`policy|statute|advocacy|service`), status (`draft|submitted|under_review|accepted|rejected|converted`), reviewer_id, review_note, motion_id nullable, supporters_count.
- `ProposalSupport`: proposal_id, user_id, company_id. Unique on proposal plus company, or on proposal plus user until A lands.
- `ProposalComment`: proposal_id, user_id, body, hidden_at. Moderation reuses the messaging report pattern.
- Commands: `SubmitProposal`, `SupportProposal`/`WithdrawSupport`, `CommentOnProposal`, `ReviewProposal`, and `ConvertProposalToMotion`, which creates the motion through the existing motion creation path and links `motion_id`.
- Rule: once a proposal reaches the support threshold (a new `site_settings` field), it moves to `under_review` automatically.

### C2. Petitions with certificates
- `Petition`: slug, title, body, target (for example a ministry), demands, owner_company_id, created_by, status (`draft|pending_approval|open|closed|delivered|withdrawn`), signature_goal, opens_at, closes_at, delivered_at, delivery_note, signatures_count.
- `PetitionSignature`: petition_id, company_id, user_id, signer_name, signer_role, comment, signed_at, ip_hash, revoked_at. Uniqueness is (petition_id, company_id), which means **one signature per member company**. Until A lands, use (petition_id, user_id). Only signers in good standing may sign, through the `CompanyStanding` contract.
- `PetitionCertificate`: petition_id, kind (`petition_record` for the whole delivered petition | `signatory` per signature), signature_id nullable, serial, verify_token, content_hash (SHA-256 of a canonical JSON of title, demands and signatory list), issued_at, revoked_at, revoked_reason.
- Service: extract a generic `CertificateIssuer` (serial, token, QR) from `app/Services/CertificateService.php` without changing that service's behaviour. Turn `VerifyController` into a resolver chain so `/verify/{token}` can resolve membership, petition and voucher tokens.
- **PDF:** add `barryvdh/laravel-dompdf` (a new dependency that needs approval) to render `petitions/certificate.blade.php`. The PDF carries the QR, serial and content hash. Phase 1 makes the certificate verifiable through hash plus QR. Phase 2 (optional) adds a PAdES digital signature with a federation X.509 key (`tcpdf` signing), with the key held in secrets.
- Commands: `CreatePetition`, `ApprovePetition` (admin), `SignPetition`, `RevokeSignature`, `ClosePetition`, `DeliverPetition` (issues the record certificate), `IssueSignatoryCertificate`.
- Queries: `ListPetitions`, `GetPetition`, `ExportSignatures` (CSV and PDF annex).

### Migrations
`proposals`, `proposal_supports`, `proposal_comments`, `petitions`, `petition_signatures`, `petition_certificates`.

### Routes / pages
- Member `/account/proposals` (list, create, and a show page with support and comments), `/petitions` (index), `/petitions/{slug}` (sign), and `/account/petitions/{slug}/certificate` (PDF).
- Admin `/admin/proposals` (review queue, convert to motion) and `/admin/petitions` (approve, close, deliver, export, revoke).
- Public: the extended `/verify/{token}`.
- API: `/api/v1/proposals` and `/api/v1/petitions`, plus `POST /api/v1/petitions/{id}/signatures` (`governance:read|write`).

### Events
`ProposalSubmitted`, `ProposalSupported`, `ProposalReviewed`, `ProposalConvertedToMotion`, `PetitionOpened`, `PetitionSigned`, `PetitionClosed`, `PetitionDelivered`, `PetitionCertificateIssued`.

### Tests
- Petition signing: the double-sign race (unique index), and ineligible signers being refused.
- Certificates: hash stability, verify-page resolution for each certificate type, and revocation shown on the verify page.
- Proposals: conversion to a motion keeping quorum and tier defaults.
- Regression: existing voting tests stay green.

**Effort:** 14 tasks (proposals 5, petitions 6, certificate/PDF/verify chain 3).

---

## 6. Sub-project D: Member Benefits (new context `Benefits`)

### Domain model
- `BenefitPartner`: name, slug, logo_path, website, contact_name/email, partner_category_id (reuses `partner_categories`), is_active.
- `Benefit`: partner_id, title, slug, summary, terms, kind (`discount_percent|discount_fixed|free_service|access`), value, currency, redemption_method (`code_static|code_unique|voucher_qr|partner_link|manual`), static_code (encrypted), url, min_tier_rank, eligible_plan_ids JSON, requires_good_standing, per_company_limit, total_limit, starts_at, ends_at, status (`draft|published|paused|expired`).
- `BenefitCode`: benefit_id, code (encrypted plus a lookup hash), redemption_id nullable.
- `BenefitRedemption`: benefit_id, company_id, user_id, code_id nullable, voucher_token (QR to `/verify/{token}`), status (`issued|used|expired|cancelled`), issued_at, used_at, confirmed_by, value_estimate_cents.
- Domain `BenefitEligibility`: tier rank, plan list, standing and limits together decide eligibility, and the result explains why.

### Migrations
`benefit_partners`, `benefits`, `benefit_codes`, `benefit_redemptions`.

### Commands / queries
- Commands: `CreateBenefit`/`UpdateBenefit`/`PublishBenefit`/`PauseBenefit`, `ImportBenefitCodes` (CSV), `RedeemBenefit` (claims a code with `FOR UPDATE SKIP LOCKED`, the same pattern as the outbox claim in `8e1808c`), `MarkRedemptionUsed`, and the scheduled `ExpireRedemptions`.
- Queries: `BenefitCatalogueForMember`, `BenefitAdminList`, `RedemptionReport` (per partner, tier and month, with estimated value delivered to members).

### Routes / pages
Member `/benefits`, `/benefits/{slug}` and `/account/benefits`. Admin `/admin/benefits`, `/admin/benefit-partners` and `/admin/benefits/report`. The voucher check runs through `/verify/{token}`. API `GET /api/v1/benefits` and `POST /api/v1/benefits/{id}/redemptions` (`benefits:read|write`).

### Events
`BenefitPublished`, `BenefitRedeemed`, `BenefitRedemptionUsed`, `BenefitCodePoolLow`.

### Tests
The eligibility matrix, a race on the last unique code, the per-company limit, lapsed standing blocking redemption, and the voucher verify page.

**Effort:** 9 tasks. Standing comes through the `CompanyStanding` interface (WP0), so B is not a hard blocker.

---

## 7. Sub-project E: B2B opportunities and matchmaking analytics (extend `Network`)

### Domain model
- `MatchImpression`: viewer_user_id, candidate_user_id, score, score_band, surface (`matches_page|directory|api`), shown_at. Logged from `GetMatchesHandler` and API `DirectoryController@matches` with batched inserts.
- Alter `connections`: add `source` (`match_suggestion|directory|search|api|event`), `match_score_band` and `accepted_at`.
- `Opportunity` (deal): connection_id nullable, buyer and seller user/company ids, title, kind (`supply|purchase|partnership|joint_bid|export`), stage (`lead|meeting|proposal|negotiation|won|lost`), estimated_value_cents, currency, closed_at, lost_reason, created_by. `OpportunityStageChange` keeps the history.
- `MatchFeedback`: connection_id, rater_user_id, rating 1 to 5, reason tags.
- Read model `matchmaking_funnel_daily`: date, sector, score_band, impressions, requests, accepted, opportunities, won, won_value_cents. A scheduled projector builds it, in the same style as `UsageRollup`.

### Migrations
`match_impressions`, alter `connections`, `opportunities`, `opportunity_stage_changes`, `match_feedback`, `matchmaking_funnel_daily`.

### Commands / queries
- Commands: `LogMatchImpressions`, `CreateOpportunity`, `AdvanceOpportunityStage`, `RateMatch`, and the scheduled `ProjectMatchmakingFunnel`.
- Queries: `MatchmakingFunnel` (date range, sector, score band), `MatchQualityReport` (acceptance and win rate by score band, used to calibrate the `MatchScorer` weights), `TopConnectors`, `MyOpportunities`.

### Routes / pages
- Member `/account/opportunities` (pipeline board), plus a "Log a deal" action and a feedback prompt on accepted connections.
- Admin `/admin/network/analytics` (funnel, score-band table, sector heatmap, CSV).
- API `GET/POST /api/v1/opportunities` (`opportunities:read|write`).

### Events
`ConnectionAccepted` (if not already emitted by the respond flow), `OpportunityCreated`, `OpportunityStageChanged`, `OpportunityWon`, `OpportunityLost`, `MatchRated`.

### Tests
Projector arithmetic over a seeded fixture, score-band boundaries, privacy (only the parties see an opportunity), blocked members excluded, and impression logging that stays batched.

**Effort:** 10 tasks.

---

## 8. Effort summary

| Sub-project | Tasks | Dependencies |
|---|---|---|
| A Company Registry | 12 | WP0 |
| B Dues and Subscriptions | 8 | A (hard) |
| C Proposals + Petitions + certificates | 14 | WP0; A soft |
| D Benefits | 9 | WP0; B soft |
| E Opportunities + analytics | 10 | A soft |
| WP0 + WP7 shared and integration work | 5 | n/a |
| **Total** | **58** | |

## 9. Work packages

Each package is one implementer agent on its own branch or worktree. Order: **WP0, then WP1, WP3, WP4, WP5 and WP6 in parallel, then WP2 after WP1, then WP7 last.**

- **WP0: Shared contracts (2 tasks, first).**
  - Add `Domain/Shared/Contracts/CompanyStanding`, with a default implementation where an approved member counts as in good standing.
  - Add a `CurrentCompany` resolver that returns null until A lands.
  - Extract `CertificateIssuer` from `CertificateService`, and add the `/verify/{token}` resolver chain in `VerifyController`.
  - Why first: this removes the main shared-file conflicts.
- **WP1: Company Registry (A).** A new `Companies` context, `routes/companies.php`, `routes/api_companies.php`, the alter migrations on four existing tables, and the backfill.
- **WP2: Dues and Subscriptions (B).** Needs WP1. Swaps in the real `CompanyStanding` binding. Edits `ApproveMembershipApplication` and `PlanRequestAdminController`, which are conflict hotspots with any Plans or Membership work.
- **WP3: Governance proposals (C1).** Touches the motion creation path (`UpdateMotion`/`MotionPublisher`). Avoid running it in parallel with other voting changes.
- **WP4: Petitions + certificates (C2).** Adds dompdf (`composer.json`/`composer.lock` are a hotspot) and registers a petition resolver in the verify chain.
- **WP5: Benefits (D).** A fully new context with a voucher resolver in the verify chain. Low conflict risk.
- **WP6: Opportunities + analytics (E).** Alters `connections` and edits `GetMatchesHandler`, `RequestConnectionHandler`, API `DirectoryController` and `NetworkAdminController`. This overlaps with the current network/outbox hardening branches (`95d993f`, `8e1808c`), so rebase late.
- **WP7: Integration (3 tasks, last).**
  - Wire route includes in `routes/web.php` and `routes/api.php`, admin nav entries and dashboard tiles (`AdminDashboardController`).
  - Register the new events in `EventEntitlement.php` and the new scopes in the API scope registry. Update developer docs (`GetDeveloperDocsHandler`).
  - Add seeders and demo data, then run the full test suite and `pint`.

**Shared files rule:** WP1 and WP3 to WP6 create only their own route files, migrations and contexts. Only WP7 edits `routes/web.php`, `routes/api.php`, the admin nav partial, `EventEntitlement.php`, the scope registry and `routes/console.php`. Only WP4 edits `composer.json`. Use timestamped migration prefixes per package (A `2026_10_08_10*`, B `_20*`, C `_30*`, D `_40*`, E `_50*`) to avoid ordering clashes.

**Recommended: 8 work packages (WP0 to WP7)**, with up to 5 in parallel after WP0.
