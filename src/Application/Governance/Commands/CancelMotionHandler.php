<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

use Domain\Governance\Exceptions\MotionRuleViolation;
use Domain\Governance\Policies\MotionPolicy;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\Services\MemberStandingProvider;
use Domain\Governance\ValueObjects\MotionStatus;

final readonly class CancelMotionHandler
{
    public function __construct(
        private MotionRepository $motions,
        private MotionPolicy $policy,
        private MemberStandingProvider $standings,
    ) {}

    public function __invoke(CancelMotion $command): void
    {
        $motion = $this->motions->snapshot($command->motionId) ?? throw MotionRuleViolation::notFound();
        $actor = $this->standings->for($command->actorId);

        $this->policy->assertCanCancel($actor, $motion);

        $this->motions->update($motion->id, [
            'status' => MotionStatus::CANCELLED,
            'cancelled_at' => now(),
            'cancel_reason' => $command->reason,
        ]);
        $this->motions->log($motion->id, 'cancelled', $actor->userId, ['reason' => $command->reason]);
    }
}
