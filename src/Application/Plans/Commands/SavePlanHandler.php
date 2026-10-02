<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

use Domain\Plans\Repositories\PlanRepository;

final class SavePlanHandler
{
    public function __construct(private readonly PlanRepository $plans) {}

    public function __invoke(SavePlan $command): int
    {
        if ($command->planId === null) {
            return $this->plans->create($command->attributes);
        }

        $this->plans->update($command->planId, $command->attributes);

        return $command->planId;
    }
}
