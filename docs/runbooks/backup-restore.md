# Runbook: Backup and restore (PostgreSQL)

The `backup` service in `deploy/compose.production.yml` runs `deploy/backup/backup.sh` on `BACKUP_CRON`
(default `15 2 * * *` UTC): `pg_dump --format=custom`, archive sanity-check with `pg_restore --list`,
upload to `s3://$BACKUP_S3_BUCKET/$BACKUP_S3_PREFIX/<db>-<UTC timestamp>.dump`, then delete dumps older
than `BACKUP_RETENTION_DAYS` (default 30). Works with AWS S3, Cloudflare R2, MinIO, Backblaze B2, etc. via `BACKUP_S3_ENDPOINT`.

Host `.env` variables: `BACKUP_S3_BUCKET`, `BACKUP_S3_PREFIX`, `BACKUP_S3_ENDPOINT`, `BACKUP_AWS_ACCESS_KEY_ID`,
`BACKUP_AWS_SECRET_ACCESS_KEY`, `BACKUP_AWS_REGION`, `BACKUP_RETENTION_DAYS`, `BACKUP_CRON`.
Use a bucket-scoped key; enable bucket versioning/object lock if available as a second retention layer.
Uploaded files (`storage-app` volume or the S3 disk) are **not** covered — back those up separately.

```sh
C="docker compose -f docker-compose.yml -f deploy/compose.production.yml"
$C exec backup sh -c '. /tmp/backup.env && sh /backup/backup.sh'   # on-demand backup
$C logs --since 24h backup                                          # verify last night's run
```

## Restore
1. Restore to a scratch database first (default target `<db>_restore`) and inspect it:
   `$C exec backup sh -c '. /tmp/backup.env && sh /backup/restore.sh latest'`
   (or pass a specific object name such as `underground-20261007T021500Z.dump`).
2. To replace production: announce downtime, `php artisan down` in `app`, stop `app horizon outbox scheduler pgbouncer`,
   take a fresh backup, then `sh /backup/restore.sh <object> <db-name>`, start services, `php artisan up`, check `/up`.
3. Test a restore at least monthly; record duration (RTO) and the dump timestamp (RPO <= 24 h).
