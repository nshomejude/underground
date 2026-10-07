<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

use Application\Payments\Commands\InitiatePayment;
use Domain\Network\Access\MemberStandingReader;
use Domain\Plans\Plan;
use Domain\Plans\PlanChangeRequest;
use Domain\Plans\Policies\PlanChangePolicy;
use Domain\Plans\Repositories\PlanChangeRequestRepository;
use Domain\Plans\Repositories\PlanRepository;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Plans\PlanSubscriptionRecord;
use Shared\Bus\CommandBus;
use Shared\Outbox\Outbox;

final class StartPlanCheckoutHandler
{
    public function __construct(
        private readonly PlanRepository $plans,
        private readonly PlanChangeRequestRepository $requests,
        private readonly MemberStandingReader $members,
        private readonly PlanChangePolicy $policy,
        private readonly Outbox $outbox,
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(StartPlanCheckout $command): string
    {
        $standing = $this->members->standing($command->userId)
            ?? throw RuleViolation::notFound('Member not found.');

        if ($standing->tierRank === 0) {
            throw RuleViolation::forbidden('Only approved members can buy a plan.', 'plan_id');
        }

        $target = $this->plans->find($command->planId)
            ?? throw RuleViolation::notFound('Plan not found.');

        if (! $target->isSoldOnline()) {
            throw RuleViolation::invalid('This plan cannot be bought online yet. Please send a plan request instead.', 'plan_id');
        }

        $requestId = $target->tierSlug === $standing->tierSlug ? null : $this->upgradeRequestFor($command->userId, $standing->tierRank, $standing->tierSlug, $target);

        $subscription = PlanSubscriptionRecord::query()->create([
            'user_id' => $command->userId,
            'plan_id' => $target->id,
            'plan_change_request_id' => $requestId,
            'status' => PlanSubscriptionRecord::PENDING,
            'amount_minor' => $target->priceMinor,
            'currency' => $target->currency,
        ]);

        $intentId = (string) $this->commands->dispatch(new InitiatePayment(
            purpose: 'plan_subscription',
            payableType: 'plan_subscription',
            payableId: (string) $subscription->id,
            payerUserId: $command->userId,
            amountMinor: (int) $target->priceMinor,
            currency: $target->currency,
            channel: $command->channel,
            msisdn: $command->msisdn,
            idempotencyKey: $command->idempotencyKey,
            description: 'FECAPME '.$target->name.' plan',
        ));

        $subscription->forceFill(['last_intent_id' => $intentId])->save();

        return $intentId;
    }

    /** An upgrade goes through a plan request (reused when the member retries the same plan). */
    private function upgradeRequestFor(int $userId, int $rank, ?string $tierSlug, Plan $target): int
    {
        $pending = $this->requests->pendingFor($userId, forUpdate: true);

        if ($pending !== null && $pending->toPlanId === $target->id) {
            return (int) $pending->id();
        }

        $this->policy->assertCanRequest($rank, $target, $pending !== null, null, $tierSlug);

        $current = $tierSlug !== null ? $this->plans->forTier($tierSlug) : null;
        $request = PlanChangeRequest::request($userId, $current, $target, null, 'Online checkout');
        $this->requests->save($request);
        $this->outbox->record(...$request->releaseEvents());

        return (int) $request->id();
    }
}
