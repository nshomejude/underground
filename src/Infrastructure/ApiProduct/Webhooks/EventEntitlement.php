<?php

declare(strict_types=1);

namespace Infrastructure\ApiProduct\Webhooks;

use App\Models\User;
use Shared\Api\ScopePolicy;

/**
 * Which events a member may receive: the event must be in the webhook catalogue, the member's tier must
 * allow the scope that unlocks it, and the event goes only to the member it belongs to (payload `member_id`).
 * Fail closed: an event without an owner reaches nobody unless its type is in `api.webhooks.public_events`
 * (genuinely public facts, such as a petition opening).
 */
final class EventEntitlement
{
    public function __construct(private readonly ScopePolicy $scopes) {}

    /** @return array<string, string> event type => required scope */
    public function catalogue(): array
    {
        return (array) config('api.webhooks.events', []);
    }

    /** @return list<string> event types this member may subscribe to */
    public function subscribableFor(User $user): array
    {
        $allowed = $this->scopes->allowedFor($user);

        return array_values(array_keys(array_filter($this->catalogue(), fn (string $scope) => in_array($scope, $allowed, true))));
    }

    public function allows(User $user, StoredEvent $event): bool
    {
        $scope = $this->catalogue()[$event->type] ?? null;
        if ($scope === null || ! in_array($scope, $this->scopes->allowedFor($user), true)) {
            return false;
        }

        if (in_array($event->type, (array) config('api.webhooks.public_events', []), true)) {
            return true;
        }

        $owner = $event->payload['member_id'] ?? null;

        return $owner !== null && (int) $owner === (int) $user->getKey();
    }
}
