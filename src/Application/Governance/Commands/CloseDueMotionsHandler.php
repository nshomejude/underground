<?php

declare(strict_types=1);

namespace Application\Governance\Commands;

use Application\Governance\Support\MotionFinaliser;
use Domain\Governance\Repositories\MotionRepository;

final readonly class CloseDueMotionsHandler
{
    public function __construct(
        private MotionRepository $motions,
        private MotionFinaliser $finaliser,
    ) {}

    public function __invoke(CloseDueMotions $command): int
    {
        $closed = 0;

        foreach ($this->motions->dueToClose() as $id) {
            if ($this->finaliser->finalise($id, null, [])) {
                $closed++;
            }
        }

        return $closed;
    }
}
