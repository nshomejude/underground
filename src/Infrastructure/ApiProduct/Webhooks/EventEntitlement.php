<?php

declare(strict_types=1);

namespace Infrastructure\ApiProduct\Webhooks;

use App\Models\User;
use Shared\Api\ScopePolicy;

/**
 * Which events a member may receive: the event must be in the webhook catalogue, the member's tier must
 * allow the scope that unlocks it, and member-scoped events (payload `member_id`) go only to that member.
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

        $owner = $event->payload['member_id'] ?? null;

        return $owner === null || (int) $owner === (int) $user->getKey();
    }
}
