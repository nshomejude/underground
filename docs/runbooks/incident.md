# Runbook: Incident response

## 1. Triage (first 5 minutes)
- Declare an incident owner; open a channel/thread; note start time.
- Severity: **SEV1** site down / data loss / security breach; **SEV2** major feature broken (payments, login);
  **SEV3** degraded or single-feature.
- Recent change? Check the last `Deploy` run and `cat $DEPLOY_PATH/.deployed_tag .previous_tag`.

## 2. Look
```sh
C="docker compose -f docker-compose.yml -f deploy/compose.production.yml"
$C ps                                   # health + restart counts
$C logs --since 15m app nginx horizon outbox scheduler
curl -fsS "$APP_URL/up"
$C exec app php artisan horizon:status
$C exec postgres psql -U "$DB_USERNAME" -c "select state,count(*) from pg_stat_activity group by 1;"
$C exec redis redis-cli info memory | head
docker stats --no-stream
```

## 3. Mitigate (prefer the fastest safe action)
| Symptom | Action |
|---|---|
| Broke right after a deploy | Roll back: `APP_TAG=$(cat .previous_tag) bash deploy/remote-deploy.sh $(cat .previous_tag)` or dispatch `Deploy` with that tag |
| Queue backlog / stuck jobs | `$C restart horizon`; inspect failed jobs `php artisan queue:failed` |
| Outbox not relaying | `$C restart outbox`; check logs for the failing event |
| DB connection exhaustion | `$C restart pgbouncer`; look for long transactions in `pg_stat_activity` |
| Container OOM-killed | Raise limit in `deploy/compose.production.yml`, redeploy |
| Need to stop traffic | `$C exec app php artisan down --retry=60` |
| Data corruption | Stop writers, follow `backup-restore.md` (restore to scratch DB first) |
| Suspected compromise | Isolate host, rotate `APP_KEY`/DB/S3/SSH/GHCR credentials, preserve logs before restarting |

## 4. Recover and follow up
- Confirm `/up`, a login, and a test payment flow; `php artisan up`.
- Within 48 h write a blameless post-mortem: timeline, impact, root cause, what detection missed, action items with owners.
