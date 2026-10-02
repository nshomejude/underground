<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

use Application\Governance\Support\MotionFinaliser;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Domain\Governance\Policies\MotionPolicy;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\Services\MemberStandingProvider;

final readonly class CloseMotionEarlyHandler
{
    public function __construct(
        private MotionRepository $motions,
        private MotionPolicy $policy,
        private MemberStandingProvider $standings,
        private MotionFinaliser $finaliser,
    ) {}

    public function __invoke(CloseMotionEarly $command): void
    {
        $motion = $this->motions->snapshot($command->motionId) ?? throw MotionRuleViolation::notFound();
        $actor = $this->standings->for($command->actorId);

        $this->policy->assertCanCloseEarly($actor, $motion, now());

        $this->finaliser->finalise($motion->id, $actor->userId, ['closed_early' => true, 'reason' => $command->reason]);
    }
}
