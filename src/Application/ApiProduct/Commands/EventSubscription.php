<?php

declare(strict_types=1);

namespace Application\ApiProduct\Commands;

use App\Models\User;
use Domain\ApiProduct\Exceptions\ApiProductException;
use Infrastructure\ApiProduct\Webhooks\EventEntitlement;

/** Validates a requested event list against what the member is entitled to subscribe to. */
final class EventSubscription
{
    /**
     * @param  list<string>  $events
     * @return list<string>
     */
    public static function validated(EventEntitlement $entitlement, User $user, array $events): array
    {
        $events = array_values(array_unique($events));
        if ($events === []) {
            throw ApiProductException::invalid('events', 'Choose at least one event.');
        }
        $allowed = $entitlement->subscribableFor($user);
        foreach ($events as $event) {
            if (! in_array($event, $allowed, true)) {
                throw ApiProductException::invalid('events', "You cannot subscribe to [{$event}].");
            }
        }

        return $events;
    }
}
