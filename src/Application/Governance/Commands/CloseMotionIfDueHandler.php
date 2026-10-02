<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

use Application\Governance\Support\MotionFinaliser;
use Domain\Governance\Repositories\MotionRepository;

final readonly class CloseMotionIfDueHandler
{
    public function __construct(
        private MotionRepository $motions,
        private MotionFinaliser $finaliser,
    ) {}

    public function __invoke(CloseMotionIfDue $command): bool
    {
        $motion = $this->motions->snapshot($command->motionId);

        if ($motion === null || ! $motion->isDue(now())) {
            return false;
        }

        return $this->finaliser->finalise($motion->id, null, []);
    }
}
