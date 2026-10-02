<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

use Domain\Plans\Repositories\PlanChangeRequestRepository;
use Domain\Shared\Exceptions\RuleViolation;

final class WithdrawPlanChangeHandler
{
    public function __construct(private readonly PlanChangeRequestRepository $requests) {}

    public function __invoke(WithdrawPlanChange $command): void
    {
        $request = $this->requests->find($command->requestId);

        // Someone else's request looks exactly like a missing one.
        if ($request === null || $request->userId !== $command->userId) {
            throw RuleViolation::notFound('Plan request not found.');
        }

        $request->withdraw();
        $this->requests->save($request);
    }
}
