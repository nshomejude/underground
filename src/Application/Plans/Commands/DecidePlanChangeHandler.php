<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

use DateTimeImmutable;
use Domain\Plans\Repositories\PlanChangeRequestRepository;
use Domain\Plans\Repositories\PlanRepository;
use Domain\Plans\Services\MemberTierUpgrader;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;

final class DecidePlanChangeHandler
{
    public function __construct(
        private readonly PlanChangeRequestRepository $requests,
        private readonly PlanRepository $plans,
        private readonly MemberTierUpgrader $upgrader,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(DecidePlanChange $command): bool
    {
        $request = $this->requests->find($command->requestId, forUpdate: true)
            ?? throw RuleViolation::notFound('Plan request not found.');

        $now = new DateTimeImmutable;
        $request->decide($command->reviewerId, $command->approve, $command->responseNote, $now);

        $applied = false;
        if ($command->approve) {
            $target = $this->plans->find($request->toPlanId);
            $applied = $target !== null && $this->upgrader->upgrade($request->userId, $target->tierSlug);
        }

        $request->concludeDecision($applied, $now);
        $this->requests->save($request);
        $this->outbox->record(...$request->releaseEvents());

        return $applied;
    }
}
