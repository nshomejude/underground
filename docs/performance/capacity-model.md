# Capacity model — 1M registered / 50k concurrently active

Status: estimate (2026-10). Built from the 200k-user local measurements in
[`2026-10-perf-review.md`](2026-10-perf-review.md). It must be confirmed with `tests/load/k6/mixed.js`
on production-shaped staging before purchase. Every number below is a planning input, not a measurement at 50k.

## 1. Load per active user

"Concurrently active" means a logged-in user with the app open in the last 5 minutes.

| Behaviour (share of the 50k) | Requests per user | Requests/s |
|---|---|---|
| Thread open, polling every 5 s (30% = 15k) | 0.20/s poll + 0.01/s page | **3,150** |
| Browsing: directory, profiles, votes, dues, dashboards (55% = 27.5k) | 1 page / 20 s think time = 0.05/s | **1,375** |
| Idle tab, unread-badge refresh only (15% = 7.5k) | 1 / 60 s | 125 |
| Writes: messages, votes, connects, payments (of the above) | ~2% of requests | ~90 |
| Partner API keys | measured separately | 200 |
| **Peak total** | | **~4,850 req/s** |
| With adaptive polling (5 s while typing, 15–30 s idle, pause when tab hidden) | | **~2,200 req/s** |
| AGM voting spike (10k voters in 10 min, ~6 requests each) | | +100 req/s on top |

Polling is 65% of all traffic. It is the cheapest endpoint, but the most frequent one, so its per-request cost sets most of the bill.

## 2. Cost per request (after the indexes in `2026_10_10_000001_performance_indexes`)

| Request type | Queries now | DB time | PHP CPU (est.) | Queries after fixes in the review |
|---|---|---|---|---|
| Poll (`/account/messages/{id}/poll`) | ~13 (session read and write, 4 rate-limiter rows in DB cache, auth, standing, 3 message queries) | ~5 ms | ~15 ms | 4, with sessions, cache and throttle in Redis |
| Page render (directory, votes, dues) | 50–90 (≈40 of them NavMenu standing N+1) | 60–1,000 ms | ~50 ms | 10–20 |
| API key request | ~8 + 1 `api_usage` insert + 1 `personal_access_tokens` update | ~5 ms | ~20 ms | 6 (batch `last_used_at`) |

## 3. App tier (php-fpm)

Busy workers = req/s × service time:

- Poll: 3,150 × 0.025 s = 79
- Pages: 1,500 × 0.12 s = 180
- API and writes: 290 × 0.08 s = 23
- **≈ 280 busy workers** at peak. With 2× headroom for GC, slow clients and bursts, plan **560 php-fpm children**.

CPU: about 60% of service time is PHP CPU, which is roughly 170 cores busy. At a 60% utilisation target that is **≈ 280 vCPU**.
Pick one of the following:

| Option | Nodes | Notes |
|---|---|---|
| php-fpm (baseline) | 18 × 16 vCPU / 32 GB, `pm.max_children=32`, OPcache with JIT off, preloading | ~70 MB per child, so ~2.3 GB per node for workers |
| Same with adaptive polling | 10 × 16 vCPU | polling drops from 79 to ~25 busy workers |
| Octane (Swoole/FrankenPHP) and adaptive polling | 6 × 16 vCPU | needs a review for stateful singletons (MemberAccess caches) before switching |

Run at least N+2 nodes across two availability zones behind the load balancer. Session affinity is not required once sessions are in Redis.

## 4. PostgreSQL

Query rate at peak: 4,850 req/s × ~8 queries (after fixes) is about **40k queries/s**. Almost all are index point lookups.
Before the fixes it is about 150k/s, and the DB-backed sessions and cache add ~10k writes/s.

- **Primary**: 32 vCPU / 256 GB RAM, NVMe with 20k+ IOPS. Working set at 1M users: messages ~7.5 GB, connections ~2.8 GB,
  votes ~2.2 GB (extrapolated ×5 from the 4.1 GB database at 200k), indexes included. This fits in `shared_buffers=64GB` plus
  the OS cache. Settings: `effective_cache_size=192GB`, `work_mem=32MB`, `random_page_cost=1.1`, `max_connections=300`.
- **Replicas**: 2 streaming replicas (1 in the second AZ). Route directory, matches, analytics, exports and revenue-share
  reports to `read` connections (Laravel `read`/`write` split with `sticky=true`). The replicas also give HA failover through Patroni or the managed service.
- **PgBouncer** (transaction pooling) on every app node or as a 2-node pair:
  `max_client_conn=2000`, `default_pool_size=60` per database and user on the primary (≈ 2 × cores), `reserve_pool_size=10`,
  and `default_pool_size=40` per replica. 560 php-fpm children then share ~60 server connections.
  Use PgBouncer ≥ 1.21 with `max_prepared_statements=200`, or set `PDO::ATTR_EMULATE_PREPARES => true` in `config/database.php` (pgsql `options`).
  `SET LOCAL` and advisory locks must stay inside transactions. The ledger `pg_advisory_xact_lock` already does.
- Autovacuum: `messages`, `sessions` (until moved), `cache`, `jobs`, `api_usage` and `payment_intents` are hot-update tables. Set
  `autovacuum_vacuum_scale_factor=0.02` on them, and partition `api_usage` and `audit_logs` by month (retention by `DROP PARTITION`).

## 5. Redis

| Use | Ops/s at peak | Memory |
|---|---|---|
| Sessions (`SESSION_DRIVER=redis`) | ~9,700 (read and write per request) | 50k × 2 KB ≈ 100 MB, 1M dormant sessions ≈ 2 GB at 120 min TTL |
| Rate limiter (`throttle:*`, 2–4 ops per request) | ~15,000 | small |
| Cache (`CACHE_STORE=redis`): directory countries, tier names, tallies, NavMenu standing | ~5,000 | < 1 GB |
| Queue (`QUEUE_CONNECTION=redis`): notifications, outbox, webhooks | ~500 | small |

**Two instances**: (a) sessions, cache and throttle: 8 GB, 2 vCPU primary plus a replica (≈ 30k ops/s is well within one core);
(b) queue: separate, with `maxmemory-policy noeviction` so jobs are never evicted. Horizon or several `queue:work` processes
(≈ 16 workers) on 2 dedicated worker nodes, plus the scheduler on one of them (`onOneServer()`).

## 6. Summary

| Tier | Baseline (5 s polling) | With review fixes and adaptive polling |
|---|---|---|
| App | 18 × 16 vCPU (560 fpm children) | 10 × 16 vCPU (or 6 with Octane) |
| Workers | 2 × 8 vCPU | 2 × 8 vCPU |
| Postgres | 1 primary 32 vCPU / 256 GB and 2 replicas | same; peak primary CPU ~35% instead of saturated |
| PgBouncer | 60 server connections per primary, 2,000 clients | same |
| Redis | 8 GB sessions/cache/throttle and 2 GB queue (each with a replica) | same |

**Biggest lever**: the polling interval. Moving messages to SSE or WebSockets (Laravel Reverb) removes ~3,000 req/s of
PHP work. One Reverb node can hold 50k idle connections.
