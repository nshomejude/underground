<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

use Application\Governance\Support\MotionPublisher;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\Services\MemberStandingProvider;

final readonly class PublishMotionHandler
{
    public function __construct(
        private MotionRepository $motions,
        private MemberStandingProvider $standings,
        private MotionPublisher $publisher,
    ) {}

    public function __invoke(PublishMotion $command): void
    {
        $motion = $this->motions->snapshot($command->motionId) ?? throw MotionRuleViolation::notFound();

        $this->publisher->publish($motion, $this->standings->for($command->actorId));
    }
}
