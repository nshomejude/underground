# Runbook: audit_logs and api_usage growth (retention and monthly partitioning)

`audit_logs` gets one row per bus command (`Shared\Bus\Middleware\AuditLogMiddleware`) and
`api_usage` one row per API request. At the target load (about 4,800 req/s at peak) both
reach tens of millions of rows a month. Retention runs today; partitioning is an ops
procedure for when a table passes about 50 M rows or pruning starts to lag.

## 1. Retention (implemented, scheduled)

| Table | Job | Schedule | Window |
|---|---|---|---|
| `audit_logs` | `php artisan audit:prune` | daily 03:40 | `AUDIT_RETENTION_DAYS` (default 400 days, config `audit.retention_days`) |
| `api_usage` | `php artisan api:usage-rollup` (rolls up yesterday, then prunes) | daily 00:20 | 40 days (`UsageRollup::RETAIN_RAW_DAYS`); totals stay in `api_usage_daily` |

Both delete in id-ordered batches of 10,000 rows, so no statement holds locks for long and
autovacuum keeps up. Check after a large first run:

```sql
SELECT relname, n_live_tup, n_dead_tup, last_autovacuum
FROM pg_stat_user_tables WHERE relname IN ('audit_logs', 'api_usage');
```

If `n_dead_tup` stays above about 20% of `n_live_tup`, run `VACUUM (ANALYZE) audit_logs;`
(it does not block reads or writes).

Before shortening `AUDIT_RETENTION_DAYS`, confirm the legal and audit retention requirement
with the finance and compliance owners. Export the rows first if they must be archived:

```bash
psql -c "\copy (SELECT * FROM audit_logs WHERE created_at < now() - interval '400 days') TO 'audit-archive.csv' CSV HEADER"
```

## 2. Monthly partitioning (ops procedure, not automated)

Partitioning swaps the batched DELETE for `DROP TABLE` of a whole month, which is instant and
leaves no bloat. It is not done in a migration because converting a live table needs a
maintenance window and a row copy. Do it per table, starting with `audit_logs`.

Constraints:
- A partitioned table's primary key must include the partition key, so the key becomes
  `(id, created_at)`. Nothing references `audit_logs.id` or `api_usage.id` by foreign key,
  so this is safe. Check again before running: `SELECT conname FROM pg_constraint WHERE confrelid = 'audit_logs'::regclass;` must return no rows.
- `created_at` must be `NOT NULL`. Backfill NULLs first (`UPDATE audit_logs SET created_at = now() WHERE created_at IS NULL;`).

### Steps (audit_logs; api_usage is the same with its own columns)

1. **Create the partitioned twin** with the same columns:

   ```sql
   BEGIN;
   CREATE TABLE audit_logs_p (LIKE audit_logs INCLUDING DEFAULTS) PARTITION BY RANGE (created_at);
   ALTER TABLE audit_logs_p ALTER COLUMN created_at SET NOT NULL;
   ALTER TABLE audit_logs_p ADD PRIMARY KEY (id, created_at);
   CREATE INDEX ON audit_logs_p (actor_id, created_at);
   CREATE INDEX ON audit_logs_p (command);
   -- one partition per month: the retained window plus the next 3 months
   CREATE TABLE audit_logs_2026_10 PARTITION OF audit_logs_p FOR VALUES FROM ('2026-10-01') TO ('2026-11-01');
   -- ... repeat per month ...
   CREATE TABLE audit_logs_default PARTITION OF audit_logs_p DEFAULT;
   COMMIT;
   ```

2. **Copy history** in batches outside the maintenance window (old rows never change):
   `INSERT INTO audit_logs_p SELECT * FROM audit_logs WHERE id BETWEEN :a AND :b;`

3. **Maintenance window**: put the app in maintenance mode (`php artisan down`), copy the rows
   written since step 2, then swap names and move the sequence:

   ```sql
   BEGIN;
   LOCK TABLE audit_logs IN ACCESS EXCLUSIVE MODE;
   INSERT INTO audit_logs_p SELECT * FROM audit_logs WHERE id > :last_copied_id;
   ALTER TABLE audit_logs RENAME TO audit_logs_old;
   ALTER TABLE audit_logs_p RENAME TO audit_logs;
   ALTER SEQUENCE audit_logs_id_seq OWNED BY audit_logs.id;
   ALTER TABLE audit_logs ALTER COLUMN id SET DEFAULT nextval('audit_logs_id_seq');
   COMMIT;
   ```

   `php artisan up`, check that new rows land in the current month's partition, and drop
   `audit_logs_old` after a week.

4. **Monthly upkeep** (cron or `pg_partman`): on the 20th, create next month's partition;
   once a month, `DROP TABLE` the partitions older than the retention window. After the
   switch, `audit:prune` finds nothing to delete, so leave it scheduled as a safety net.
   If rows ever land in `audit_logs_default`, a partition is missing: create it, then move
   the rows (`WITH m AS (DELETE FROM audit_logs_default RETURNING *) INSERT INTO audit_logs SELECT * FROM m;`).

### Rollback

Before `audit_logs_old` is dropped: in maintenance mode, rename the tables back and copy the
rows written since the swap into `audit_logs_old`.
