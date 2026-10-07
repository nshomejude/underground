<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

use Domain\Governance\Events\MotionClosed;
use Domain\Governance\Events\MotionClosingSoon;
use Domain\Governance\Events\MotionOpened;
use Domain\Governance\Repositories\MotionRepository;
use Shared\Outbox\Outbox;

final readonly class AnnounceMotionLifecycleHandler
{
    public function __construct(
        private MotionRepository $motions,
        private Outbox $outbox,
    ) {}

    /** @return array{opened: int, reminders: int, outcomes: int} */
    public function __invoke(AnnounceMotionLifecycle $command): array
    {
        $opened = 0;
        $reminders = 0;
        $outcomes = 0;

        foreach ($this->motions->dueToAnnounceOpening() as $id) {
            $motion = $this->motions->snapshot($id, forUpdate: true);

            if ($motion === null || $motion->opensAt === null || $motion->closesAt === null || ! $motion->isOpenNow(now())) {
                continue;
            }

            $this->motions->update($id, ['notified_at' => now()]);
            $this->outbox->record(new MotionOpened(
                motionId: $id,
                actorUserId: null,
                title: $motion->title,
                kind: $motion->kind,
                minTierRank: $motion->minTierRank,
                anonymous: $motion->anonymous,
                opensAt: $motion->opensAt->toIso8601String(),
                closesAt: $motion->closesAt->toIso8601String(),
            ));
            $opened++;
        }

        foreach ($this->motions->dueForReminder() as $id) {
            $motion = $this->motions->snapshot($id, forUpdate: true);

            if ($motion === null || $motion->closesAt === null || ! $motion->isOpenNow(now())) {
                continue;
            }

            $this->motions->update($id, ['reminder_sent_at' => now()]);

            // A motion open for a day or less needs no "closing soon" nudge on top of the opening notice.
            if ($motion->opensAt !== null && $motion->opensAt->diffInHours($motion->closesAt, true) <= 25) {
                continue;
            }

            $this->outbox->record(new MotionClosingSoon($id, $motion->closesAt->toIso8601String()));
            $reminders++;
        }

        foreach ($this->motions->decidedNotAnnounced() as $id) {
            $motion = $this->motions->snapshot($id, forUpdate: true);

            if ($motion === null || ! $motion->isDecided()) {
                continue;
            }

            $closedAt = $motion->closedAt ?? now();
            $this->motions->update($id, ['closed_notified_at' => now()]);
            $this->outbox->record(new MotionClosed(
                motionId: $id,
                actorUserId: null,
                status: $motion->status,
                outcome: (string) $motion->outcome,
                voters: array_sum(array_column($this->motions->ballots($id), 'voters')),
                closedEarly: $motion->closedEarly,
                closedAt: $closedAt->toIso8601String(),
            ));
            $outcomes++;
        }

        return ['opened' => $opened, 'reminders' => $reminders, 'outcomes' => $outcomes];
    }
}
