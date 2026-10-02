<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

use Domain\Plans\Repositories\PlanRepository;
use Domain\Shared\Exceptions\RuleViolation;

final class DeletePlanHandler
{
    public function __construct(private readonly PlanRepository $plans) {}

    public function __invoke(DeletePlan $command): void
    {
        if ($this->plans->hasPendingRequests($command->planId)) {
            throw RuleViolation::conflict('This plan has pending requests. Deactivate it instead, or resolve the requests first.', 'plan');
        }

        $this->plans->delete($command->planId);
    }
}
