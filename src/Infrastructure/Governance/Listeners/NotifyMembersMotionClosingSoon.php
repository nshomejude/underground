<?php

declare(strict_types=1);

namespace Infrastructure\Governance\Listeners;

use App\Models\Motion;
use App\Models\Vote;
use App\Notifications\MotionReminderNotification;

/** governance.motion.closing-soon.v1: 24-hour reminder to eligible members who have not voted. */
final class NotifyMembersMotionClosingSoon extends MotionNotificationListener
{
    public function __invoke(string $eventUuid, array $payload): void
    {
        $motion = Motion::query()->find($payload['motion_id'] ?? 0);

        if ($motion === null || ! $motion->isOpenNow()) {
            return;
        }

        $voted = array_flip(Vote::query()->where('motion_id', $motion->id)->pluck('user_id')->all());

        foreach ($this->eligibleMembers($motion) as $user) {
            if (! isset($voted[$user->id])) {
                $this->notifyOnce($eventUuid, $user, new MotionReminderNotification($motion));
            }
        }
    }
}
