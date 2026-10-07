#!/bin/sh
# Restore a dump from the bucket. Run inside the backup container:
#   docker compose -f docker-compose.yml -f deploy/compose.production.yml \
#     exec backup sh /backup/restore.sh <object-name|latest> [target-db]
# Target defaults to "${PGDATABASE}_restore" so production is never overwritten
# by accident; pass "$PGDATABASE" explicitly (after stopping app services) to replace it.
set -eu

obj="${1:?usage: restore.sh <object-name|latest> [target-db]}"
target="${2:-${PGDATABASE}_restore}"
prefix="${BACKUP_S3_PREFIX:-pg}"
endpoint_arg=""
[ -n "${BACKUP_S3_ENDPOINT:-}" ] && endpoint_arg="--endpoint-url ${BACKUP_S3_ENDPOINT}"

if [ "$obj" = "latest" ]; then
    # shellcheck disable=SC2086
    obj="$(aws s3 ls $endpoint_arg "s3://${BACKUP_S3_BUCKET}/${prefix}/" | awk '{print $4}' | grep '\.dump$' | sort | tail -n1)"
fi
[ -n "$obj" ] || { echo "restore: no dump found" >&2; exit 1; }

file="/tmp/$obj"
# shellcheck disable=SC2086
aws s3 cp $endpoint_arg --only-show-errors "s3://${BACKUP_S3_BUCKET}/${prefix}/$obj" "$file"

echo "restore: $obj -> database $target"
psql -d postgres -v ON_ERROR_STOP=1 -c "DROP DATABASE IF EXISTS \"$target\" WITH (FORCE);"
psql -d postgres -v ON_ERROR_STOP=1 -c "CREATE DATABASE \"$target\";"
psql -d "$target" -v ON_ERROR_STOP=1 -c 'CREATE EXTENSION IF NOT EXISTS pg_trgm; CREATE EXTENSION IF NOT EXISTS citext;'
pg_restore --no-owner --exit-on-error --jobs=4 --dbname="$target" "$file"
rm -f "$file"
echo "restore: done"
