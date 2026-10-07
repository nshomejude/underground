#!/bin/sh
# Container entrypoint for the `backup` service: installs aws-cli and runs
# backup.sh on $BACKUP_CRON via busybox crond (foreground).
set -eu
apk add --no-cache aws-cli >/dev/null
env | grep -E '^(PG|BACKUP_|AWS_)' | sed 's/^/export /; s/=\(.*\)$/="\1"/' > /tmp/backup.env
echo "${BACKUP_CRON:-15 2 * * *} . /tmp/backup.env && /bin/sh /backup/backup.sh >> /proc/1/fd/1 2>&1" | crontab -
echo "backup: scheduled '${BACKUP_CRON:-15 2 * * *}'"
exec crond -f -l 8
