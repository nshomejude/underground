# Performance review — October 2026

Branch `perf-loadtests` (hardening-scale-postgres with erp-01..11 and fees-a/b merged).
Target: 1M registered users, 50k concurrently active. PostgreSQL 16, Laravel 13, PHP 8.3.

## Deliverables

| Path | What |
|---|---|
| `database/seeders/Perf/LargeScaleSeeder.php` + `app/Console/Commands/PerfSeedCommand.php` | `php artisan perf:seed --users=N`: server-side `INSERT … SELECT generate_series` bulk generator |
| `database/migrations/2026_10_10_000001_performance_indexes.php` | 17 indexes, pgsql-guarded, `CREATE INDEX CONCURRENTLY IF NOT EXISTS`, `$withinTransaction = false` |
| `tests/load/k6/*.js`, `tests/load/k6/README.md` | login, directory, message poll, vote, pay dues (FakeGateway), API keys, mixed |
| `docs/performance/capacity-model.md` | sizing for 50k concurrent users |
| `docs/performance/plans/*` | the EXPLAIN SQL and raw `EXPLAIN (ANALYZE, BUFFERS)` output, before and after |

## 1. Dataset

`perf:seed --users=200000` on a Windows dev box (Laragon PG 16, default config): **992 s**, 4.1 GB.

| users | profiles | companies | connections | conversations | messages | votes | dues invoices | payment intents | ledger lines | revenue allocations |
|---|---|---|---|---|---|---|---|---|---|---|
| 200k | 200k | 50k | 2.0M | 1.4M | 5.0M | 2.5M | 376k | 366k | 500k | 500k |

Realism knobs:
- ~8% pending or rejected applications, ~10% unapproved or expired identity, 5% hidden profiles and 2% unverified emails, so "listed" filters are selective.
- Message traffic is skewed with `random()^2`; the hottest conversation has 4,169 messages. 10% of messages are unread.
- Connection status mix: 70% accepted, 15% pending, 10% declined, 5% blocked.
- Payments: 1 succeeded intent per paid invoice plus pending, failed and expired noise. Each succeeded intent has a balanced 2-line ledger entry (it goes through the balance and immutability triggers) and a 90/10 revenue split.
- 1,000 Sanctum API keys `"{id}|perf-token-{i}"`.

Seeder issues found and fixed on the way:
- `connections.pair_low/high` are generated columns.
- Membership references must match `FCP-YYYY-XXXXXX` (`MembershipReference`). Otherwise every page of the user throws.

## 2. Hot queries: EXPLAIN (ANALYZE, BUFFERS) at 200k

Full plans are in `plans/01..05`. Times below are warm-cache execution times; "after" means after the migration in this branch.

| # | Query (source) | Before | After | Plan finding |
|---|---|---|---|---|
| D3 | Directory page 1, `listedFor()` + `latest id` (`DirectoryReadModel::listed`) | **17,519 ms** | **1.5 ms** | Nested loop ran a **Seq Scan on membership_applications per candidate row** (151 loops × 167k rows). There is no index on `membership_applications.email`, which the correlated `EXISTS (ma.email = users.email AND status='approved')` uses. |
| — | `findByEmail` (MemberStandingReader, about 13× per page) | 117 ms each | 0.6 ms | Same missing index. Accounts for 1.5–25 s of DB time per page render (see section 3). |
| Q2b | `tierSlugs()` (`email IN (...)`) | 333 ms | 0.8 ms | Parallel Seq Scan → partial index |
| Q1 | Directory trigram search `q=` | 745 ms (no hit) / 1,099 ms ("mbarga 77") | 529 / 497 ms | **The trigram indexes are never used.** The `orWhereHas('user', name ilike)` arm becomes a hashed SubPlan inside the OR, so the planner cannot BitmapOr the three `gin_trgm_ops` indexes. Rewrite R1 below: **4.9 ms**. |
| Q1b | Paginator `count(*)` over listed members | 1,993 ms | 739 ms | Must semi-join 3 tables for every listed member. Use an estimate or a cache (rewrite list). |
| Q1c | `countries()` DISTINCT, **on every directory page** | 338 ms | 497–671 ms | Full listed-set scan; cache it. |
| Q2 | Matches candidate pool (`ORDER BY updated_at DESC LIMIT 200`) | 336 ms | 94 ms | partial `(updated_at DESC)` index on listed profiles |
| P2 | Poll `seenId` (`max(id)` by conversation, sender, read) | 6.1 ms | 0.5 ms | `perf_messages_seen` |
| P3 | Global unread badge | 13.6 ms | 5.5 ms | partial `WHERE read_at IS NULL` |
| Q5b | Unread digest sweep (`read_at IS NULL AND notified_at IS NULL`) | 10,614 ms | 1,616 ms | partial index; the rest is PHP-side (rewrite list) |
| Q6 | Motion tally on the hot motion (120k votes) | 44.7 ms | 18.0 ms | Index-only scan via `(motion_id, choice) INCLUDE (weight)`. At 1M members this is ~100 ms per view without caching. |
| — | `/account/votes`: `withCount('votes')` over 35 motions | 124 ms per render | same | Correlated count per motion (rewrite list) |
| D4 | Payments admin list by status | 154 ms | 5.5 ms | `(status, created_at DESC)` |
| Q9 | Trial balance (quarter) | 473 ms | 208 ms | Seq scans on ledger_lines and ledger_entries → covering `(entry_date) INCLUDE …` |
| Q9b | General ledger `account_code LIKE '521%'` | 107 ms | 54 ms | `varchar_pattern_ops` |
| Q11 | Revenue-share summary (quarter) | 60 / 55 ms | 17 / 23 ms | covering `(currency, occurred_on)` |
| Q10 | Analytics rollup daily counters | 250–840 ms each | 0.05–640 ms | BRIN on created_at. The seed's timestamps are not insertion-correlated, so the BRIN gain shows only on real data. `responded_at` partial: 837 → 224 ms. |
| Q7/Q8/Q3/Q4/Q13 | Dues by member, payment by id or provider ref, connections hub, conversation list, company trigram | < 10 ms | — | Already well indexed. No change needed. |
| Q12 | Company growth | 26–48 ms | — | Fine at 50k companies, but the handler loads every report into PHP (rewrite list). |

## 3. Page renders with the query log (N+1)

The harness renders pages in-process as `perf1001` with `DB::listen` (see `plans/` for the method):

| Page | Queries | DB time before index | DB time after | Main offenders |
|---|---|---|---|---|
| `/account/dues` | 51 | 1,550 ms | 64 ms | 13× `membership_applications WHERE email` + 13× `identity_verifications EXISTS` + 13× `membership_tiers`: **NavMenu N+1** |
| `/network` | 89 | 2,337 ms | 1,000 ms | NavMenu N+1 (39 queries), `countries()` 671 ms, paginator count, 26× identity EXISTS |
| `/account/votes` | 60 | 2,950 ms | 205 ms | NavMenu N+1, `withCount('votes')` 124 ms, `CloseDueMotions` command (with an `audit_logs` insert) dispatched on every GET |
| `/account/messages/{id}/poll` | ~13 | — | ~5 ms | Session UPDATE, 4 `cache` table rows for the throttle (`SELECT … FOR UPDATE`, upsert), standing lookups, then 3 message queries |
| `/network/matches` | ~100 | — | — | as /network, plus a multi-row `match_impressions` INSERT per view (72 ms) |

## 4. Indexes added (`2026_10_10_000001_performance_indexes`)

| Index | Justification |
|---|---|
| `perf_membership_applications_email_approved` (email) INCLUDE (tier_id, submitted_at) WHERE approved | D3 17.5 s → 1.5 ms, Q2b 333 → 0.8 ms |
| `perf_membership_applications_email_submitted` (email, submitted_at DESC) | `findByEmail` 117 → 0.6 ms (×13 per page) |
| `perf_identity_verifications_user_approved` (user_id) INCLUDE (expires_at) WHERE approved | directory semi-join, `isIdentityVerified()` |
| `perf_member_profiles_listed_updated` (updated_at DESC) WHERE listed | matches pool 336 → 94 ms |
| `perf_messages_unread_by_conversation`, `perf_messages_unnotified`, `perf_messages_seen` (partial) | badge, markRead, digest 10.6 → 1.6 s, seenId 6 → 0.5 ms |
| `perf_votes_motion_choice_weight` (motion_id, choice) INCLUDE (weight) | tally index-only, 45 → 18 ms. The old `votes_motion_id_choice_index` becomes redundant; drop it in a later migration. |
| `perf_payment_intents_status_created` | admin and reconciliation lists 154 → 5.5 ms |
| `perf_ledger_lines_entry_date` (covering), `perf_ledger_lines_account_code_pattern` | trial balance 473 → 208 ms, GL by prefix 107 → 54 ms |
| `perf_revenue_allocations_period` (covering) | summary 60 → 17 ms |
| BRIN `votes.created_at`, `connections.created_at`, `api_usage.created_at`; `connections(responded_at) WHERE accepted`; `membership_applications(submitted_at)` | daily analytics rollup counters |

Build time at 200k: 28 s total, CONCURRENTLY. At 1M expect ~3 min. Writes are not blocked. If a build is interrupted, `DROP INDEX CONCURRENTLY` the `INVALID` index (`pg_index.indisvalid = false`) and re-run.

## 5. Code changes recommended (not applied: perf branch adds files only)

Ordered by impact.

1. **`src/Shared/Navigation/NavMenu.php:78`**: `app(MemberAccess::class)->canUseNetwork($user)` is evaluated for every menu item that has `member.approved` middleware (~13 per page). `MemberAccess` is not a singleton, so `EloquentMemberStandingReader::$tierCache` (`…/Eloquent/Network/EloquentMemberStandingReader.php:51-57`) never hits. Fix: compute `canUseNetwork` once per request (static memo keyed by user id), and register `MemberAccess` and `MemberStandingReader` as `scoped()` in their provider. Saves ~39 queries per page view.
2. **`.env` / config: `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`**. Each request does a session UPDATE plus 2–4 rate-limiter row writes (`SELECT … FOR UPDATE` on `cache`). At ~4,800 req/s that is >15k row writes/s of pure overhead and vacuum churn. Move all three to Redis (see capacity model).
3. **`src/Application/Network/Support/DirectoryReadModel.php:65-73`**: the search OR includes `orWhereHas('user', name ilike)`, which disables every trigram index (Q1). Replace it with one expression: `whereRaw("(coalesce(display_name,'')||' '||coalesce(headline,'')||' '||coalesce(organisation_name,'')) ilike ?")`. `display_name` defaults to the user's name; keep it synced on rename. Back it with `CREATE INDEX CONCURRENTLY member_profiles_search_trgm ON member_profiles USING gin ((…same expression…) gin_trgm_ops)` in the same PR, because it must match the code byte for byte. Measured 497 ms → **4.9 ms** (`plans/05`).
4. **`DirectoryReadModel.php:186-190` `countries()`** runs on every directory render (340–670 ms). Cache it for 10 min (`Cache::remember('directory.countries', 600, …)`).
   **`src/Application/Network/Queries/SearchDirectoryHandler.php:49`** `paginate()` adds an exact `count(*)` (740 ms). Use `simplePaginate()` (next/prev), or cache the total per filter hash for 60 s.
5. **`app/Models/User.php:122` `isIdentityVerified()`**: an `EXISTS` per call, 13–78× per page (via standings and views). Memoize per model instance, or eager-load an `approvedIdentity` relation.
6. **`src/Application/Messaging/Queries/PollConversationHandler.php:36-40`**: every poll recomputes the global unread count with a 3-table subquery. Return it only every Nth poll, or cache `unread:{user}` for 15 s and bust it on send/markRead. Make polling adaptive in the thread JS: 5 s while active, 15–30 s idle, stop when `document.hidden`. Longer term, use Reverb or SSE (capacity model section 6).
7. **`src/Infrastructure/Messaging/EloquentMessageRepository.php:60-90` `unreadGroupsOlderThan()`**: loads every unread message with 3 eager relations into memory, then runs an `exists()` per group (N+1). Use `chunkById(1000)` with a `created_at >= now()-48h` floor, and pre-fetch "notified within the hour" in one grouped query.
8. **`src/Application/Governance/Support/MemberMotionBuckets.php:16,34` `withCount('votes')`**: correlated count per motion per render (124 ms at 200k, ~600 ms at 1M). Use a `votes_count` column on `motions` maintained in `CastVoteHandler` (increment on first vote only), or `Cache::remember("motion:{id}:count", 30)`. Cache the tally in `EloquentMotionRepository.php:46` for 5–10 s during open votes as well.
9. **`app/Http/Controllers/VoteController.php:32`** dispatches `CloseDueMotions` (UPDATE scan plus `audit_logs` insert) on every GET of the votes list. The scheduler already closes motions, so remove it from the read path or gate it with `Cache::lock` once per minute.
10. **`src/Shared/Api/Http/AuthenticateApiKey.php:44`**: `last_used_at` UPDATE on every API request (hot-row contention per key). Write only when older than 60 s.
    **`src/Application/Network/Opportunities/Support/MatchImpressionLog.php:41`**: synchronous multi-row INSERT per matches view. Queue it (`dispatch(...)->afterResponse()`).
11. **`src/Application/Analytics/Rollup.php:39-51,102`** `approvedMembers()` + `profilesByEmail()` load all approved members (1M rows) into PHP arrays. Aggregate in SQL (`GROUP BY tier`, `jsonb_array_elements_text(sectors)`) or `cursor()`.
    **`Rollup.php:162`**: `votes GROUP BY motion_id` over the whole table daily. Restrict it to non-closed motions or use the `motions.votes_count` column from item 8.
12. **`src/Application/Investment/Queries/CompanyGrowthHandler.php:41`** loads every submitted report. Filter `fiscal_year IN (year, year-1)` in SQL. Fine today, but it grows linearly.
13. `src/Shared/Bus/Middleware/AuditLogMiddleware.php:41`: synchronous `audit_logs` INSERT for every bus command, including query-like commands. Partition `audit_logs` monthly; consider skipping successful read-only commands.

## 6. Capacity estimate (detail: `capacity-model.md`)

- ~4,850 req/s at peak with 5 s polling (65% polls), ~2,200 req/s with adaptive polling.
- App: ~280 busy php-fpm workers → **560 children on ~18 × 16 vCPU** (10 with fixes 1, 2 and 6; ~6 with Octane).
- DB: 1 primary (32 vCPU / 256 GB) and 2 read replicas. PgBouncer transaction pooling: 60 server connections and 2,000 clients. Use PgBouncer ≥ 1.21 prepared statements, or emulate prepares.
- Redis: 8 GB sessions/cache/throttle (~30k ops/s) and a separate queue instance.
- Biggest unknowns, to verify with `k6 mixed.js` at `SCALE=10 → 50`: real PHP CPU per page with OPcache on Linux, and the poll share.

## 7. Reproduce

```bash
php artisan migrate:fresh --seed --force
php artisan perf:seed --users=200000
psql -f docs/performance/plans/hot-queries.sql            # \set v = a perf user id (base + i)
php artisan migrate --force                                # applies the performance indexes
```
