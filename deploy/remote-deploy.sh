#!/usr/bin/env bash
# Runs ON the Docker host from $DEPLOY_PATH. Usage:
#   IMAGE_BASE=ghcr.io/org/repo HEALTH_URL=https://app.example/up bash deploy/remote-deploy.sh <tag>
# Pulls <tag>, runs the one-shot `migrate` service, restarts services one at a
# time, checks /up and rolls back to the previously deployed tag on failure.
# The previous tag is kept in .deployed_tag (current) / .previous_tag.
set -euo pipefail

NEW_TAG="${1:?usage: remote-deploy.sh <image-tag>}"
: "${IMAGE_BASE:?IMAGE_BASE required}"
HEALTH_URL="${HEALTH_URL:-http://127.0.0.1:${APP_PORT:-8080}/up}"
PREV_TAG="$(cat .deployed_tag 2>/dev/null || true)"

compose() {
    docker compose -f docker-compose.yml -f deploy/compose.production.yml "$@"
}

health_check() {
    for _ in $(seq 1 30); do
        if curl -fsS --max-time 5 "$HEALTH_URL" >/dev/null; then return 0; fi
        sleep 5
    done
    return 1
}

rollout() {
    local tag="$1"
    export APP_TAG="$tag" IMAGE_BASE
    echo "==> Pulling $IMAGE_BASE-{app,web}:$tag"
    compose pull app web migrate
    echo "==> Running migrations"
    compose run --rm migrate
    local services=(app nginx horizon outbox scheduler)
    if compose config --services | grep -qx reverb; then services+=(reverb); fi
    for svc in "${services[@]}"; do
        echo "==> Restarting $svc"
        compose up -d --no-deps --wait "$svc" || compose up -d --no-deps "$svc"
    done
    # Horizon picks up new code only after terminate; its restart policy brings it back.
    compose exec -T horizon php artisan horizon:terminate || true
}

if rollout "$NEW_TAG" && health_check; then
    [ -n "$PREV_TAG" ] && [ "$PREV_TAG" != "$NEW_TAG" ] && echo "$PREV_TAG" > .previous_tag
    echo "$NEW_TAG" > .deployed_tag
    echo "==> Deployed $NEW_TAG"
    docker image prune -f >/dev/null || true
    exit 0
fi

echo "!! Deploy of $NEW_TAG failed health check" >&2
if [ -z "$PREV_TAG" ]; then
    echo "!! No previous tag recorded; manual intervention required" >&2
    exit 1
fi
echo "==> Rolling back to $PREV_TAG (migrations are NOT reverted; see docs/runbooks/deploy.md)" >&2
export APP_TAG="$PREV_TAG"
for svc in app nginx horizon outbox scheduler; do compose up -d --no-deps "$svc"; done
if compose config --services | grep -qx reverb; then compose up -d --no-deps reverb; fi
health_check && echo "==> Rolled back to $PREV_TAG" >&2 || echo "!! Rollback health check also failed" >&2
exit 1
