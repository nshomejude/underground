#!/bin/sh
# pg_dump (custom format) -> S3-compatible bucket, then prune objects older
# than BACKUP_RETENTION_DAYS. Env: PG*, BACKUP_S3_BUCKET, BACKUP_S3_PREFIX,
# BACKUP_S3_ENDPOINT (optional, e.g. https://<acct>.r2.cloudflarestorage.com),
# BACKUP_RETENTION_DAYS, AWS_* credentials.
set -eu

ts="$(date -u +%Y%m%dT%H%M%SZ)"
file="/tmp/${PGDATABASE}-${ts}.dump"
key="${BACKUP_S3_PREFIX:-pg}/${PGDATABASE}-${ts}.dump"
endpoint_arg=""
[ -n "${BACKUP_S3_ENDPOINT:-}" ] && endpoint_arg="--endpoint-url ${BACKUP_S3_ENDPOINT}"

echo "backup: dumping ${PGDATABASE} -> s3://${BACKUP_S3_BUCKET}/${key}"
pg_dump --format=custom --compress=9 --no-owner --file="$file"
pg_restore --list "$file" >/dev/null   # sanity: archive is readable
# shellcheck disable=SC2086
aws s3 cp $endpoint_arg --only-show-errors "$file" "s3://${BACKUP_S3_BUCKET}/${key}"
rm -f "$file"

cutoff="$(date -u -d "@$(( $(date +%s) - ${BACKUP_RETENTION_DAYS:-30} * 86400 ))" +%Y%m%dT%H%M%SZ)"
# shellcheck disable=SC2086
aws s3 ls $endpoint_arg "s3://${BACKUP_S3_BUCKET}/${BACKUP_S3_PREFIX:-pg}/" | awk '{print $4}' | while read -r obj; do
    stamp="$(echo "$obj" | sed -n 's/.*-\([0-9]\{8\}T[0-9]\{6\}Z\)\.dump$/\1/p')"
    if [ -n "$stamp" ] && [ "$stamp" \< "$cutoff" ]; then
        echo "backup: pruning $obj"
        aws s3 rm $endpoint_arg --only-show-errors "s3://${BACKUP_S3_BUCKET}/${BACKUP_S3_PREFIX:-pg}/$obj"
    fi
done
echo "backup: done ${key}"
