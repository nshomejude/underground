<?php

declare(strict_types=1);

namespace Infrastructure\Governance\Listeners;

use App\Models\Motion;
use App\Notifications\MotionOpenedNotification;

/** governance.motion.opened.v1: tell every member who may vote that a motion is open. */
final class NotifyMembersMotionOpened extends MotionNotificationListener
{
    public function __invoke(string $eventUuid, array $payload): void
    {
        $motion = Motion::query()->find($payload['motion_id'] ?? 0);

        if ($motion === null || ! $motion->isOpenNow()) {
            return;
        }

        foreach ($this->eligibleMembers($motion) as $user) {
            $this->notifyOnce($eventUuid, $user, new MotionOpenedNotification($motion));
        }
    }
}
