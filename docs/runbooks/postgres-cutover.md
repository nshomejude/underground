# PostgreSQL cutover runbook

Moves production from MySQL to PostgreSQL 16. MySQL is left untouched so rollback is
"point the env back and restart". Expect 15–30 minutes of maintenance for the current
data volume; rehearse on staging first with a fresh production dump.

## Before the window

- PostgreSQL 16 reachable from the app hosts; database and owner role created:
  ```sql
  CREATE ROLE fecapme LOGIN PASSWORD '…';
  CREATE DATABASE fecapme OWNER fecapme;
  \c fecapme
  CREATE EXTENSION IF NOT EXISTS pg_trgm;
  CREATE EXTENSION IF NOT EXISTS citext;
  ```
  (Both extensions are "trusted" on PG 13+, so the migrations can also create them as
  the database owner; creating them up front avoids surprises on managed hosts.)
- The image includes `pdo_pgsql` **and** `pdo_mysql`. Keep `pdo_mysql` until the copy is
  done and MySQL is retired (it is needed only by `db:copy-from-mysql`).
- Set the source connection env on the host that runs the copy:
  `SOURCE_DB_HOST`, `SOURCE_DB_PORT`, `SOURCE_DB_DATABASE`, `SOURCE_DB_USERNAME`, `SOURCE_DB_PASSWORD`.
- Rehearse: run steps 4–6 against a scratch PostgreSQL database and time them.

## Cutover

1. **Announce** the maintenance window to members (banner + email) at least 24h ahead.
2. **Maintenance mode:** `php artisan down --retry=60`. Stop Horizon/queue workers, the
   outbox relay and the scheduler so nothing writes to MySQL.
3. **Final MySQL backup:**
   `mysqldump --single-transaction --routines --triggers -u … fecapme | gzip > fecapme-$(date +%F-%H%M).sql.gz`
   and copy it off the host.
4. **Schema on PostgreSQL:** with `DB_CONNECTION=pgsql` pointing at the new database,
   `php artisan migrate --force`.
5. **Copy data:** `php artisan db:copy-from-mysql --chunk=1000`.
   - It refuses to run if `users` already has rows (`--force` overrides).
   - It tries `SET session_replication_role = replica` to skip FK checks during the load;
     that needs a superuser. Without it the copy still works but tables are loaded in
     MySQL's listing order with foreign keys enforced — if a FK error appears, re-run
     with `--only=` in dependency order (users, membership_tiers, … then children).
   - Generated columns are skipped; sequences (`id`, `outbox_events.seq`) are reset to
     `MAX()` afterwards.
6. **Verify:** the command ends with a source-vs-target row-count table and exits non-zero
   on any mismatch. Re-check any time with `php artisan db:copy-from-mysql --verify-only`.
   Also run `php artisan db:missing-fk-indexes` (should print nothing missing).
7. **Switch env:** `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT=5432` (or the PgBouncer
   host/6432 with `DB_PGBOUNCER=true`), `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, then
   `php artisan config:cache`.
8. **Restart** app (php-fpm), Horizon/queue workers, the outbox relay and the scheduler.
9. **Smoke test** as a real member and an admin:
   - log in (and 2FA for admin);
   - directory search, including a mixed-case query (`aMa`);
   - send a message and see it in the other member's inbox;
   - cast a vote on an open motion;
   - an API call with an API key (`GET /api/v1/directory`) and check usage is metered;
   - admin: approve a pending verification.
10. **Open up:** `php artisan up`.

## Rollback

Until PostgreSQL has taken real writes you care about, rollback is: `php artisan down`,
point the env back at MySQL (`DB_CONNECTION=mysql` + old host/credentials),
`php artisan config:cache`, restart everything, `php artisan up`. MySQL was not modified.

After writes have happened on PostgreSQL, rolling back loses them; decide explicitly.

Keep MySQL running **read-only** for 7 days (`SET GLOBAL read_only = ON; SET GLOBAL super_read_only = ON;`),
then take a last dump, archive it, decommission it, and drop `pdo_mysql` and the
`mysql_source` connection.

## PostgreSQL settings (starting values)

Tune after a week of `pg_stat_statements` data. For a dedicated DB host with RAM = R:

| setting | value |
| --- | --- |
| `shared_buffers` | 25% of R |
| `effective_cache_size` | 70% of R |
| `work_mem` | 16MB |
| `maintenance_work_mem` | 512MB (≤ 5% of R) |
| `max_connections` | 200 (the app connects through PgBouncer) |
| `random_page_cost` | 1.1 (SSD) |
| `shared_preload_libraries` | `pg_stat_statements` |
| `pg_stat_statements.track` | `all` |
| `log_min_duration_statement` | 500ms |
| `idle_in_transaction_session_timeout` | 60s |

Then `CREATE EXTENSION pg_stat_statements;` in the app database.

### Connection pooling

`docker-compose.yml` runs PgBouncer in transaction-pooling mode (`pool_mode=transaction`,
`default_pool_size=50`). Point the app at it with `DB_HOST=pgbouncer`, `DB_PORT=6432`,
`DB_PGBOUNCER=true`; the last turns on emulated prepares, since server-side prepared
statements don't survive transaction pooling. Run migrations against PostgreSQL
directly (not through PgBouncer): `CREATE INDEX CONCURRENTLY` and advisory locks are
session-level.

### Read replicas

Set `DB_READ_HOSTS=replica1,replica2` to send reads to replicas (`sticky` keeps a
request's reads on the primary after it writes). Leave it unset to use the primary for
everything.
