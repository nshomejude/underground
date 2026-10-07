#!/bin/sh
# Container entrypoint for every PHP service (app/php-fpm, horizon, outbox,
# scheduler, migrate): wait for the configured database, require APP_KEY,
# build the environment-dependent caches, then hand off to the given CMD.
# Migrations are NOT run here — the one-shot `migrate` service does that.
set -eu

case "${DB_CONNECTION:-mysql}" in
    pgsql) DEFAULT_HOST=postgres; DEFAULT_PORT=5432 ;;
    mysql|mariadb) DEFAULT_HOST=mysql; DEFAULT_PORT=3306 ;;
    *) DEFAULT_HOST=""; DEFAULT_PORT="" ;;
esac

DB_HOST="${DB_HOST:-$DEFAULT_HOST}"
DB_PORT="${DB_PORT:-$DEFAULT_PORT}"

if [ -n "$DB_HOST" ] && [ -n "$DB_PORT" ]; then
    echo "Waiting for ${DB_CONNECTION:-mysql} at ${DB_HOST}:${DB_PORT}..."
    tries=0
    until nc -z "$DB_HOST" "$DB_PORT" 2>/dev/null; do
        tries=$((tries + 1))
        if [ "$tries" -ge 60 ]; then
            echo "Database did not become reachable in time, giving up." >&2
            exit 1
        fi
        sleep 1
    done
    echo "Database is reachable."
fi

# APP_KEY is a real production secret and must be supplied by the
# environment (see README "Known gaps") — this image does not generate or
# persist one for you, since there is nowhere durable to write it to inside
# an immutable container.
if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY is not set. Generate one with 'php artisan key:generate --show'" >&2
    echo "and pass it in as the APP_KEY environment variable." >&2
    exit 1
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

exec "$@"
