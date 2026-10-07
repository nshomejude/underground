<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

use Domain\Network\Access\MemberStandingReader;
use Domain\Plans\PlanChangeRequest;
use Domain\Plans\Policies\PlanChangePolicy;
use Domain\Plans\Repositories\PlanChangeRequestRepository;
use Domain\Plans\Repositories\PlanRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;

final class RequestPlanChangeHandler
{
    public function __construct(
        private readonly PlanRepository $plans,
        private readonly PlanChangeRequestRepository $requests,
        private readonly MemberStandingReader $members,
        private readonly PlanChangePolicy $policy,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(RequestPlanChange $command): int
    {
        $standing = $this->members->standing($command->userId)
            ?? throw RuleViolation::notFound('Member not found.');

        $target = $this->plans->find($command->planId)
            ?? throw RuleViolation::invalid('That plan is not available.', 'plan_id');

        $current = $standing->tierSlug !== null ? $this->plans->forTier($standing->tierSlug) : null;

        $amount = $this->policy->assertCanRequest(
            $standing->tierRank,
            $target,
            $this->requests->pendingFor($command->userId, forUpdate: true) !== null,
            $command->amountCents,
            $standing->tierSlug,
        );

        $request = PlanChangeRequest::request($command->userId, $current, $target, $amount, $command->note);
        $this->requests->save($request);
        $this->outbox->record(...$request->releaseEvents());

        return (int) $request->id();
    }
}
