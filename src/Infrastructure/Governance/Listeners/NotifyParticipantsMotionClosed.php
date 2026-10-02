<?php

declare(strict_types=1);

namespace Infrastructure\Governance\Listeners;

use App\Models\Motion;
use App\Models\User;
use App\Models\Vote;
use App\Notifications\MotionClosedNotification;

/** governance.motion.closed.v1: outcome email to the members who voted and to the creator. */
final class NotifyParticipantsMotionClosed extends MotionNotificationListener
{
    public function __invoke(string $eventUuid, array $payload): void
    {
        $motion = Motion::query()->find($payload['motion_id'] ?? 0);

        if ($motion === null || ! $motion->isDecided()) {
            return;
        }

        $ids = Vote::query()->where('motion_id', $motion->id)->pluck('user_id')->push($motion->created_by)->unique()->values();

        foreach ($ids->chunk(200) as $chunk) {
            foreach (User::query()->whereIn('id', $chunk)->get() as $user) {
                $this->notifyOnce($eventUuid, $user, new MotionClosedNotification($motion));
            }
        }
    }
}
