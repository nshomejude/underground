<?php

declare(strict_types=1);

namespace Application\Governance\Support;

use Domain\Governance\Events\MotionOpened;
use Domain\Governance\Policies\MotionPolicy;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\ValueObjects\MemberStanding;
use Domain\Governance\ValueObjects\MotionSnapshot;
use Domain\Governance\ValueObjects\MotionStatus;
use Shared\Outbox\Outbox;

/** Publishes a draft: opens it now, or schedules it for its opening time. */
final readonly class MotionPublisher
{
    public function __construct(
        private MotionRepository $motions,
        private MotionPolicy $policy,
        private Outbox $outbox,
    ) {}

    public function publish(MotionSnapshot $motion, MemberStanding $actor): void
    {
        $this->policy->assertCanPublish($actor, $motion);

        $now = now();
        $opens = $motion->opensAt !== null && $motion->opensAt->isFuture() ? $motion->opensAt : $now;
        $this->policy->assertWindow($opens, $motion->closesAt);

        $opensNow = $opens->lte($now);

        $this->motions->update($motion->id, [
            'status' => MotionStatus::OPEN,
            'opens_at' => $opens,
            'published_at' => $now,
        ] + ($opensNow ? ['notified_at' => $now] : []));
        $this->motions->log($motion->id, 'published', $actor->userId, ['opens_at' => $opens->toIso8601String()]);

        if ($opensNow) {
            $this->outbox->record(new MotionOpened(
                motionId: $motion->id,
                actorUserId: $actor->userId,
                title: $motion->title,
                kind: $motion->kind,
                minTierRank: $motion->minTierRank,
                anonymous: $motion->anonymous,
                opensAt: $opens->toIso8601String(),
                closesAt: $motion->closesAt->toIso8601String(),
            ));
        }
    }
}
