# API-first, event-driven, CQRS platform: design

Date: 2026-10-02. Status: draft for review.

## Goal

Make the FECAPME platform API-first, domain-driven, event-driven and CQRS, and offer the
API as a product to members for integration with their own systems.

## Decisions (agreed)

- **API consumer:** members' own systems. Members of each tier (rank 3: Institutional/Corporate Partner, Honorary/Special; rank 2: Standard
  Company, Cooperative/Association; rank 1: Micro/Small Enterprise, Startup) get API keys. Tiers act as pricing and quota bands.
  External third-party developer programs are out of scope.
- **Event/CQRS depth:** in-process CQRS with a transactional outbox. No event sourcing. No new
  infrastructure: stays on MySQL and the database queue (`QUEUE_CONNECTION=database`). Redis can replace
  the queue later without touching the domain.
- **Migration strategy:** strangler by capability. One capability at a time moves into `src/`. The site
  stays working throughout. The existing Feature tests and the all-pages smoke test are the regression net.
- **Out of scope:** billing and monetisation beyond tier-included quotas, event sourcing, a separate
  developer-account program, mobile apps.

## Current state

- Laravel 13, PHP 8.3 monolith. Blade UI, session auth, email verification, TOTP two-factor.
- `src/{Domain,Application,Infrastructure,Interfaces}` holds a DDD core for four contexts (Content,
  Engagement, Insights, Membership). `/api/v1` exposes about 15 mostly public endpoints for these.
- The member network (profiles, connections, messaging, voting, verification, plans, certificates) is
  conventional Laravel: `app/Models`, `app/Services`, `app/Http/Controllers`, session routes. Business
  logic is not reachable through the API and is duplicated relative to `src/`.
- No API authentication, no OpenAPI spec, no metering, no webhooks.

## 1. Core (`src/Shared`)

- `CommandBus` and `QueryBus`. Handlers are resolved from the container by command/query class.
- Commands are immutable write DTOs. Handlers return an identifier or nothing. Queries are immutable
  read DTOs returning view-model DTOs. Query handlers may read directly with SQL and do not load
  aggregates.
- Command middleware pipeline, in order: audit log, idempotency (by `Idempotency-Key` where supplied),
  database transaction. Query middleware: none by default.
- Blade controllers and API controllers are thin: validate input, build the command or query, dispatch,
  map the result to a response. Neither contains business rules.
- Authorization is a domain policy called by the handler, never by the controller alone. `MemberAccess`
  rules move into policies in `Domain/*`. `MemberAccess` stays as a thin facade until its callers are
  migrated.

## 2. Domain model and events

New bounded contexts alongside the existing four, one per migrated capability:

| Context | Aggregates / key concepts | Representative events |
|---|---|---|
| Plans | MembershipPlan, PlanChangeRequest | `PlanChangeRequested`, `PlanChangeDecided` |
| Network | MemberProfile, Connection | `ProfileUpdated`, `ConnectionRequested`, `ConnectionAccepted`, `ConnectionWithdrawn` |
| Messaging | Conversation, Message | `MessageSent`, `MessageReported` |
| Governance | Motion, Vote | `MotionOpened`, `VoteCast`, `MotionClosed` |
| Verification | IdentityVerification, CompanyVerification | `VerificationSubmitted`, `IdentityVerified`, `CompanyVerified`, `VerificationRejected` |

- Aggregates record events; the repository persists the aggregate and the recorded events together.
- Events are immutable, carry a `uuid`, `occurred_at`, aggregate id, actor id and a versioned type name
  (for example `network.connection.accepted.v1`). Payloads are additive-only within a version.
- Existing Eloquent models stay as the persistence layer behind repository interfaces; tables are not
  rewritten.

## 3. Transactional outbox

- Table `outbox_events`: `id (uuid)`, `type`, `version`, `aggregate_type`, `aggregate_id`, `payload (json)`,
  `occurred_at`, `published_at (nullable)`, `attempts`.
- Written in the same DB transaction as the state change (command middleware). A scheduled relay
  command publishes unpublished rows in order per aggregate to internal listeners via queued jobs, then
  stamps `published_at`.
- Delivery is at-least-once. Listeners must be idempotent, keyed on the event `uuid`.
- Listeners replace direct calls: notifications (`app/Notifications`), read-model updates, webhook
  fan-out, audit.
- Relay failures are retried with backoff; permanently failing rows are flagged and surfaced in admin.

## 4. API v1 (member network)

- Resources under `/api/v1` for directory, profile, connections, messages, motions and votes,
  verification status and plans. Each endpoint dispatches a command or query; no endpoint contains logic.
- **Auth:** hashed API keys (Sanctum tokens with abilities), owned by a verified member, with scopes such
  as `directory:read`, `connections:write`, `messages:write`, `motions:vote`. Scopes are capped by tier
  and the member's verification state; the existing `MemberAccess` rules (approved membership, verified
  email, identity verified for connecting, accepted connection for messaging) are enforced unchanged.
- **Conventions:** RFC 7807 `application/problem+json` errors; cursor pagination; `Idempotency-Key` on
  unsafe methods; ETag/`If-None-Match` on reads; URL-path versioning with `Deprecation` and `Sunset`
  headers; consistent `data` envelope (as in the existing `/api/v1` index).
- **OpenAPI 3.1** spec generated from route and DTO definitions, served at `/api/v1/openapi.json`, and
  contract-tested.
- Existing public `/api/v1` content endpoints keep working and are rewritten onto the buses.

## 5. API as a product

- **Key management** in the member account area: create, name, scope, rotate and revoke keys; key shown
  once; only hash stored.
- **Limits and quotas** by tier (rate per minute and monthly quota), enforced in middleware.
- **Metering:** request middleware records per-key usage into `api_usage` (key, endpoint, status, time);
  daily rollups feed a usage view for the member and an admin overview.
- **Webhooks:** members register endpoints and subscribe to event types (a subset of the domain events,
  filtered to what the member is entitled to see). Deliveries are signed with HMAC-SHA256, carry the
  event uuid, are retried with exponential backoff, and are logged with a manual replay option.
- **Docs:** developer documentation rendered in-app from the OpenAPI spec. A sandbox mode with seeded
  test data is a stretch item, built last.

## 6. Testing

- Every migrated capability keeps its existing Feature tests and must pass the all-pages smoke test.
- New: handler unit tests; API contract tests against the OpenAPI spec; outbox tests (atomic with the
  state change, idempotent redelivery, ordering per aggregate); auth/scope tests per endpoint and tier;
  webhook signature and retry tests.

## Build order (each step is its own plan and is shippable)

1. Core: buses and middleware, outbox and relay, API key auth and scopes, problem+json, OpenAPI skeleton.
2. Plans (pilot capability, proves the pattern end to end).
3. Profiles and network.
4. Messaging.
5. Governance (voting).
6. Verification.
7. Metering, webhooks, key-management UI and developer docs.

## Risks and mitigations

- **Dual logic during migration:** each capability is migrated whole, and its old service is deleted in
  the same change. No capability runs on both paths.
- **Database queue throughput:** acceptable for current scale; the relay and listeners are queue-driver
  agnostic, so moving to Redis is a config change.
- **At-least-once delivery:** enforced idempotency in listeners and webhooks, tested explicitly.
- **Regression in server-rendered pages:** smoke test plus existing Feature tests gate every step.
