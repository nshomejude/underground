# FECAPME k6 load tests

Scenarios for the 1M-registered / 50k-concurrent target. Read
`docs/performance/2026-10-perf-review.md` and `docs/performance/capacity-model.md` first.

| Script | What it drives | Executor |
|---|---|---|
| `login.js` | GET /login → POST /login (CSRF + session) → /account | ramping arrival rate (`LOGIN_RPS`, default 50/s) |
| `browse_directory.js` | /network (latest, trigram `q`, sector filter, `sort=match`), /network/matches, profile, /account/connections | ramping VUs (`VUS`, default 200) |
| `poll_messages.js` | inbox → thread → poll every `POLL_SECONDS` (5) for ~1 min, 25% reply | ramping VUs (`VUS`, default 500) |
| `vote.js` | /account/votes → motion → POST cast (motions allow vote changes) | ramping arrival rate (`VOTE_RPS`, default 100/s) |
| `pay_dues.js` | /account/dues → POST pay (FakeGateway) → /payments/{intent} → poll | constant arrival rate (`PAY_RPS`, default 10/s) |
| `api_traffic.js` | `/api/v1/directory`, matches, connections, conversations, motions, dues with Sanctum bearer keys | constant arrival rate (`API_RPS`, default 200/s) |
| `mixed.js` | all of the above in capacity-model proportions; `SCALE=1` ≈ 1,000 concurrent users | per-scenario |

Thresholds (shared, `lib/common.js`): `http_req_failed < 0.5%`, business-check failures < 0.5%,
**p95 < 300 ms for reads** (`kind:read`), **p95 < 800 ms for writes** (`kind:write`). A run fails (non-zero exit) when any is breached.

## 1. Prepare staging

Staging must be production-shaped (same instance classes, PgBouncer, Redis, php-fpm/Octane settings) and isolated.

```bash
# .env on staging
APP_ENV=perf                 # perf:seed refuses other envs unless --force
PAYMENTS_GATEWAY=fake        # NEVER run pay_dues.js against real MTN/Orange credentials
SESSION_DRIVER=redis         # see the review: database sessions are a write per request
CACHE_STORE=redis
QUEUE_CONNECTION=redis

php artisan migrate:fresh --seed --force          # reference data: tiers, sectors, chart of accounts, beneficiaries
php artisan migrate --force                       # includes 2026_10_10_000001_performance_indexes (CONCURRENTLY)
php artisan perf:seed --users=1000000             # ~10M connections, ~25M messages; use --users=200000 for a quick run
```

`perf:seed` prints the Sanctum token id base, e.g. `bearer = '<1000+i>|perf-token-<i>'` → pass `PERF_TOKEN_BASE=1000`.
All perf users have password `password` and emails `perf<i>@perf.fecapme.test`. `lib/common.js#eligible()` skips the
indices the seeder deliberately makes ineligible (unverified, pending/rejected application, expired identity).

### Rate limits

The app throttles login (`throttle:10,1` per IP), message poll/send (`30,1`), votes (`30,1`) and the API (`api-tier`).
k6 load generators come from a handful of IPs, so either run distributed k6 (k6 cloud / several runners) or add the
runner IPs to an allow-list on **staging only**. Do not raise production limits to make a test pass.

## 2. Run

```bash
export BASE_URL=https://staging.fecapme.example PERF_USERS=1000000 PERF_TOKEN_BASE=1000

k6 run tests/load/k6/login.js
k6 run -e VUS=1000 tests/load/k6/browse_directory.js
k6 run -e VUS=2000 -e POLL_SECONDS=5 tests/load/k6/poll_messages.js
k6 run -e VOTE_RPS=200 tests/load/k6/vote.js
k6 run -e PAY_RPS=20 tests/load/k6/pay_dues.js
k6 run -e API_RPS=300 tests/load/k6/api_traffic.js

# sign-off: step SCALE up (5, 10, 25, 50) and stop at the first threshold breach
k6 run -e SCALE=10 -e DURATION=20m --summary-export=summary-scale10.json tests/load/k6/mixed.js
```

One k6 runner handles roughly 3–5k VUs of these HTTP-only scripts; `SCALE=50` (50k concurrent) needs ~12–15 runners
(`k6 cloud` or `xk6-distributed`).

## 3. What to watch while it runs

- `pg_stat_statements` top by `total_exec_time` (reset before each run), `pg_stat_activity` waiting on locks.
- PgBouncer `SHOW POOLS` → `cl_waiting` must stay ~0.
- php-fpm status `listen queue` / `max children reached`; Redis `instantaneous_ops_per_sec`, memory.
- `api_usage` and `jobs` growth (metering and queue writes are per request).

Reset between runs: `php artisan migrate:fresh --seed && php artisan perf:seed ...` (votes/payments are not idempotent).
