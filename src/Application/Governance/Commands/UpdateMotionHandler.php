<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

use Application\Governance\Support\MotionPublisher;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Domain\Governance\Policies\MotionPolicy;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\Services\MemberStandingProvider;
use Domain\Governance\Services\MotionAttributes;

final readonly class UpdateMotionHandler
{
    public function __construct(
        private MotionRepository $motions,
        private MotionPolicy $policy,
        private MemberStandingProvider $standings,
        private MotionPublisher $publisher,
    ) {}

    public function __invoke(UpdateMotion $command): int
    {
        $motion = $this->motions->snapshot($command->motionId) ?? throw MotionRuleViolation::notFound();
        $actor = $this->standings->for($command->actorId);

        $this->policy->assertCanEdit($actor, $motion);

        $this->motions->update($motion->id, MotionAttributes::from($command->data));
        $this->motions->log($motion->id, 'edited', $actor->userId);

        if ($command->publish && $motion->isDraft()) {
            $this->publisher->publish($this->motions->snapshot($motion->id), $actor);
        }

        return $motion->id;
    }
}
