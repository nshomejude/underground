# ERP agent 8: B2B opportunities, deal pipeline and matchmaking analytics

This file is the contract for what agent 8 adds. It extends `erp-contracts.md`. If they disagree, `erp-contracts.md` wins.

## Ownership

| Area | What agent 8 owns |
|---|---|
| Namespaces | `Domain\Network\Opportunities`, `Application\Network\Opportunities`, `Infrastructure\Persistence\Eloquent\Network\Opportunities`, `Interfaces\Http\Api\V1\Opportunities` |
| Provider | `Infrastructure\Providers\OpportunitiesServiceProvider` |
| Tables | `opportunities`, `opportunity_responses`, `deals`, `deal_stage_changes`, `match_impressions`, `match_feedback` (migrations `2026_10_08_5000*`) |
| Config | `config/matchmaking.php` (match weights, score bands, impression logging and retention) |
| Routes | `routes/opportunities.php` (web) and `routes/api_opportunities.php` (API) |

## Changes to Network files

These are small, additive edits to files the Network context owns:

- `MatchScorer` takes an optional `weights` array. Its defaults are the previous constants, so scores don't change unless config overrides them.
- `GetMatches` takes an optional `surface`, which defaults to `matches_page`. `GetMatchesHandler` logs impressions with one batched insert per page.
- `/api/v1/directory/matches` adds a `band` field to each match.

Agent 8 didn't touch block rules, pair uniqueness, pagination or the `MemberBlocked` events. Every new read and write excludes blocked pairs in both directions and answers with a 404.

## Scopes

Agent 8 merges these scopes in `boot()`:

| Scope | Granted from tier |
|---|---|
| `opportunities:read` | 1 |
| `deals:read` | 1 |
| `deals:write` | 1 |
| `matches:write` | 1 |
| `opportunities:write` | 2 |

## Events

Webhook entitlement is shown in brackets. Every id is a string.

- **`network.opportunity.created.v1`** [opportunities:read]
  - Payload: `opportunity_id, member_id, kind`
- **`network.opportunity.status_changed.v1`** [opportunities:read]
  - Payload: `opportunity_id, member_id, from, to`
  - `to` is either `closed` or `withdrawn`.
- **`network.opportunity.responded.v1`** [opportunities:read]
  - Payload: `response_id, opportunity_id, member_id (owner), responder_id`
- **`network.opportunity.stage_changed.v1`** [deals:read]
  - Payload: `opportunity_id|null, deal_id, member_id (actor), counterparty_id, from|null, to, value_minor (int|null), currency|null`
  - The aggregate is the **deal**, and `aggregate_id` is the deal id.
  - `opportunity_id` is the posting the deal came from, or null when the deal was logged straight from a connection.
  - `from` is null when the deal is created.
- **`network.match.rated.v1`** (no webhook)
  - Payload: `feedback_id, member_id, subject_type, subject_id, useful, score_band`

## API (`/api/v1`)

| Method | Path | Scope |
|---|---|---|
| GET | `/opportunities` | `opportunities:read` |
| POST | `/opportunities` | `opportunities:write` |
| GET | `/opportunities/{id}` | `opportunities:read` |
| PATCH | `/opportunities/{id}` | `opportunities:write` |
| DELETE | `/opportunities/{id}` | `opportunities:write` |
| POST | `/opportunities/{id}/status` | `opportunities:write` |
| GET | `/opportunities/{id}/matches` | `opportunities:read` |
| GET | `/opportunities/{id}/responses` | `opportunities:read` |
| POST | `/opportunities/{id}/responses` | `opportunities:write` |
| POST | `/opportunities/{id}/responses/{responseId}/decision` | `opportunities:write` |
| GET | `/deals` | `deals:read` |
| POST | `/deals` | `deals:write` |
| GET | `/deals/{id}` | `deals:read` |
| POST | `/deals/{id}/stage` | `deals:write` |
| GET | `/deals/stats` | `deals:read` |
| GET | `/matches` | `directory:read` |
| GET | `/matches/opportunities` | `opportunities:read` |
| POST | `/matches/feedback` | `matches:write` |

- `GET /opportunities` accepts the filters `mine`, `type`, `status`, `sector[]`, `region` and `q`.
- `DELETE /opportunities/{id}` withdraws the opportunity.
- `POST /opportunities/{id}/status` sets `status` to `closed` or `withdrawn`.
- `GET /opportunities/{id}/matches` is open to the owner only. Each match has a score, a band and its reasons.
- `GET /opportunities/{id}/responses` is open to the owner only.
- Accepting a response through `/decision` opens a deal at the `contacted` stage.
- `POST /deals` needs an accepted connection between the two members, or an opportunity that links them.
- `GET /deals/stats` returns the caller's own funnel.
- `GET /matches` lists member matches, with a band and reasons.
- `GET /matches/opportunities` lists the opportunities that fit the caller's company.

Every operation is registered in OpenAPI. Lists are cursor-paginated. Errors are problem+json.

## Pages

| Path | What it shows |
|---|---|
| `/account/opportunities` and `/account/opportunities/{id}` | Opportunities: browse, post, respond, matches, decide |
| `/account/deals` | The pipeline board, "Log a deal" and the member's own stats |
| `/admin/network/analytics` (+ `.csv`) | Admin analytics: funnel, score bands, sectors, regions, response times and the weights in force |

The admin nav entry is pushed to `config('admin.nav')` only when that key exists. It doesn't exist yet, so WP7 needs to add the link to `/admin/network/analytics`.

## Deal stages

The stages run `lead → contacted → negotiating → won | lost`.

- A deal can skip forward.
- A deal can move to `lost` from any open stage.
- `won` and `lost` are final.
- A deal can only be won with a positive value.
- A lost deal needs a reason.

## Score bands

| Band | Score |
|---|---|
| `high` | 70 or more |
| `medium` | 40 to 69 |
| `low` | 1 to 39 |
| `none` | 0 or null |

The bounds are configurable.
