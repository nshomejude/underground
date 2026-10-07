# Runbook: Deploy

## Pipeline
1. `CI` (`.github/workflows/ci.yml`) — Pint, advisory PHPStan, SQLite + PostgreSQL 16 tests, migration round-trip, composer/npm audit + build.
2. `Docker` (`docker.yml`) — builds `app` and `web` targets, Trivy scan (fails on CRITICAL), pushes to
   `ghcr.io/<owner>/<repo>-app|-web` on `main` (`sha-<sha>`, `main`) and on `v*.*.*` tags (`1.2.3`, `1.2`).
3. `Deploy` (`deploy.yml`) — on `v*` tag (→ production) or manual dispatch (staging/production, optional tag).
   Waits for the GitHub Environment's required reviewers, then SSHes to the host and runs `deploy/remote-deploy.sh`.

## One-time setup
**GitHub → Settings → Environments** `staging` and `production` (add required reviewers on both):

| Kind | Name | Notes |
|---|---|---|
| secret | `DEPLOY_SSH_KEY` | private key of a deploy user in the `docker` group |
| secret | `DEPLOY_KNOWN_HOSTS` | `ssh-keyscan -p <port> <host>` output |
| secret | `GHCR_PULL_TOKEN` | PAT with `read:packages` |
| var | `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_PORT` (22), `DEPLOY_PATH` (e.g. `/opt/fecapme`) | |
| var | `APP_URL` | public base URL; `<APP_URL>/up` is the health check |

**Host**: Docker Engine + Compose >= 2.26 (volume subpaths, `!reset`, `--wait`), `curl`. Create `$DEPLOY_PATH/.env`
containing every `${...:?}` variable from `docker-compose.yml` and `deploy/compose.production.yml`
(`APP_KEY`, `DB_PASSWORD`, `APP_URL`, `BACKUP_S3_BUCKET`, `BACKUP_AWS_ACCESS_KEY_ID`, `BACKUP_AWS_SECRET_ACCESS_KEY`, ...).
Never commit it. First deploy: there is no previous tag, so automatic rollback is unavailable.

## What a deploy does
1. Uploads `docker-compose.yml`, `deploy/compose.production.yml`, `deploy/remote-deploy.sh`, `deploy/backup/*`.
2. `docker login ghcr.io`, `compose pull`, `compose run --rm migrate` (direct to PostgreSQL, not PgBouncer).
3. Restarts `app nginx horizon outbox scheduler` (+ `reverb` if defined) one at a time with `--wait`; `horizon:terminate`.
4. Polls `/up` for up to 150 s. Success → tag written to `.deployed_tag`. Failure → services restarted on the previous tag and the job fails.

## Manual operations (on the host, in `$DEPLOY_PATH`)
```sh
export IMAGE_BASE=ghcr.io/<owner>/<repo>
cat .deployed_tag .previous_tag
APP_TAG=<tag> bash deploy/remote-deploy.sh <tag>        # redeploy / manual rollback
APP_TAG=$(cat .deployed_tag) docker compose -f docker-compose.yml -f deploy/compose.production.yml ps
```

## Migrations and rollback
Rollback swaps images only; **migrations are not reverted**. Keep migrations backward-compatible
(expand → deploy → contract). If a migration must be undone, take a backup first
(`docs/runbooks/backup-restore.md`), then `compose run --rm migrate php artisan migrate:rollback --step=1 --force`.
For the SQLite/MySQL → PostgreSQL move see `postgres-cutover.md`.
