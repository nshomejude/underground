# FECAPME capacity model: how it is built

| | |
|---|---|
| **Prepared by** | Mr Nshome, nshome@opesware.com, Douala, Cameroon |
| **Date** | 28 October 2026 |
| **Source** | `docs/performance/capacity-model.md` and `docs/performance/2026-10-perf-review.md` |
| **Status** | Planning estimate. Not a load test at the target size. |

## 1. What the model is

The capacity model sizes the hardware for **1 million registered members, 50,000 of them concurrently active** (logged in with the app open in the last 5 minutes). It works top-down: people become requests per second, requests become workers and queries, and those become servers. Its per-request costs come from measurements taken locally at 200,000 users in the performance review. The model itself says it must be confirmed with `tests/load/k6/mixed.js` on production-shaped staging before any hardware is bought.

## 2. Step 1: from people to requests per second

| Behaviour | Share of the 50,000 | Rate | Requests/s |
|---|---|---|---|
| Message thread open, polling every 5 s | 30% (15,000) | 0.20 poll/s + 0.01 page/s | 3,150 |
| Browsing directory, profiles, votes, dues | 55% (27,500) | 1 page per 20 s | 1,375 |
| Idle tab, unread badge refresh only | 15% (7,500) | 1 per 60 s | 125 |
| Partner API keys | measured separately | | 200 |
| **Peak total** | | | **about 4,850** |

About 65% of all traffic is message polling. With adaptive polling (5 s while typing, 15 to 30 s when idle, paused when the tab is hidden) the peak falls to about 2,200 requests/s. An annual-meeting vote (10,000 voters in 10 minutes) adds about 100 requests/s.

## 3. Step 2: the cost of one request

Measured after the indexes in migration `2026_10_10_000001_performance_indexes`.

| Request | Queries now | Queries after fixes | DB time | PHP CPU (estimate) |
|---|---|---|---|---|
| Poll | about 13 | 4 | about 5 ms | about 15 ms |
| Page render (directory, votes, dues) | 50 to 90 | 10 to 20 | 60 to 1,000 ms | about 50 ms |
| API key request | about 8, plus 2 writes | 6 | about 5 ms | about 20 ms |

The "after fixes" column assumes sessions, cache and rate limiting move to Redis, page-render N+1 queries are removed, and API `last_used_at` writes are batched.

## 4. Step 3: the app tier (php-fpm)

Busy workers = requests per second × service time.

| Traffic | Calculation | Busy workers |
|---|---|---|
| Poll | 3,150 × 0.025 s | 79 |
| Pages | 1,500 × 0.12 s | 180 |
| API and writes | 290 × 0.08 s | 23 |
| **Total** | | **about 280** |

With 2× headroom for slow clients and bursts, the plan is **560 php-fpm children**. About 60% of service time is PHP CPU, so roughly 170 cores are busy, or about 280 vCPU at a 60% utilisation target.

| Option | Nodes |
|---|---|
| php-fpm baseline | 18 × 16 vCPU / 32 GB |
| php-fpm with adaptive polling | 10 × 16 vCPU |
| Octane (Swoole/FrankenPHP) with adaptive polling | 6 × 16 vCPU, after a review of stateful singletons |

Run at least N+2 nodes across two availability zones behind a load balancer.

## 5. Step 4: PostgreSQL

Peak load is 4,850 requests/s × about 8 queries, which is **about 40,000 queries/s**, almost all index point lookups. Before the fixes it would be about 150,000/s.

- **Primary:** 32 vCPU / 256 GB RAM, NVMe with 20,000+ IOPS. The working set at 1 million users is estimated at messages 7.5 GB, connections 2.8 GB, votes 2.2 GB (the measured 4.1 GB database at 200,000 users, scaled ×5).
- **Replicas:** 2 streaming replicas. Directory, matches, analytics, exports and revenue-share reports use read connections (Laravel read/write split with sticky reads).
- **PgBouncer** (transaction pooling): 560 php-fpm children share about 60 server connections on the primary.
- **Hot tables:** `messages`, `sessions`, `cache`, `jobs`, `api_usage` and `payment_intents` get aggressive autovacuum. `api_usage` and `audit_logs` are partitioned by month.

## 6. Step 5: Redis

| Use | Operations/s at peak | Memory |
|---|---|---|
| Sessions | about 9,700 | about 100 MB active, 2 GB for 1 million dormant |
| Rate limiter | about 15,000 | small |
| Cache | about 5,000 | under 1 GB |
| Queue | about 500 | small |

Two instances: one 8 GB for sessions, cache and rate limiting; one separate queue instance with `noeviction` so jobs are never lost. About 16 queue workers run on 2 dedicated nodes, with the scheduler on one of them.

## 7. Summary of the sized platform

| Tier | Baseline (5 s polling) | With fixes and adaptive polling |
|---|---|---|
| App | 18 × 16 vCPU (560 children) | 10 × 16 vCPU (6 with Octane) |
| Workers | 2 × 8 vCPU | 2 × 8 vCPU |
| PostgreSQL | 1 primary (32 vCPU / 256 GB) and 2 replicas | same; peak primary CPU about 35% |
| PgBouncer | about 60 server connections, 2,000 clients | same |
| Redis | 8 GB sessions/cache/throttle and 2 GB queue, each with a replica | same |

**Biggest lever:** the polling interval. Moving messages to websockets (Laravel Reverb) removes about 3,000 requests/s of PHP work, and one Reverb node can hold 50,000 idle connections.

## 8. What it means for 2,000 members

This section is the author's own proportional arithmetic, not a figure from the source document. If all 2,000 members were online at once, that is 4% of the 50,000 modelled:

| Measure | Modelled peak (50,000) | Scaled to 2,000 |
|---|---|---|
| Requests per second | about 4,850 | about 200 |
| Busy php-fpm workers | about 280 | about 11 (20 to 25 children with headroom) |
| Queries per second | about 40,000 | about 1,600 |

One modest application server, one PostgreSQL instance and one Redis instance cover this. The large-cluster figures above do not apply at this size.

## 9. Limits of this model

- It is an estimate. The source document requires confirmation with the k6 mixed-load test on production-shaped staging.
- The scaled figures assume linear growth. Real traffic is bursty, for example during a vote or a mass notification.
- The "after fixes" figures depend on those fixes being applied; whether every one is in place has not been verified for this note.
