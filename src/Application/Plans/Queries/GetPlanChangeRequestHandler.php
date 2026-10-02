<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

use App\Models\PlanChangeRequest;
use Domain\Shared\Exceptions\RuleViolation;

final class GetPlanChangeRequestHandler
{
    public function __invoke(GetPlanChangeRequest $query): PlanChangeRequest
    {
        return PlanChangeRequest::query()
            ->with(['user', 'toPlan', 'fromPlan', 'reviewer'])
            ->find($query->requestId) ?? throw RuleViolation::notFound('Plan request not found.');
    }
}
