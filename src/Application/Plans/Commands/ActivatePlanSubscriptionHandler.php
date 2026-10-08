<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

use DateTimeImmutable;
use Domain\Plans\Events\PlanSubscriptionActivated;
use Domain\Plans\Repositories\PlanChangeRequestRepository;
use Domain\Plans\Repositories\PlanRepository;
use Domain\Plans\Services\MemberTierUpgrader;
use Domain\Plans\Subscriptions\SubscriptionPeriod;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\Log;
use Infrastructure\Persistence\Eloquent\Plans\PlanSubscriptionRecord;
use Shared\Outbox\Outbox;

final class ActivatePlanSubscriptionHandler
{
    public function __construct(
        private readonly PlanRepository $plans,
        private readonly PlanChangeRequestRepository $requests,
        private readonly MemberTierUpgrader $upgrader,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ActivatePlanSubscription $command): bool
    {
        $subscription = PlanSubscriptionRecord::query()->lockForUpdate()->find($command->subscriptionId);

        if ($subscription === null) {
            return false;
        }

        if (! in_array($subscription->status, [PlanSubscriptionRecord::PENDING, PlanSubscriptionRecord::FAILED], true)) {
            if ((string) $subscription->last_intent_id === $command->intentId) {
                return false; // a repeated settlement
            }

            // Another payment already settled this checkout: this one is a double charge (M1).
            throw RuleViolation::conflict('This checkout was already settled by another payment.', 'status');
        }

        if ($command->currency !== $subscription->currency || $command->amountMinor < (int) $subscription->amount_minor) {
            Log::warning('Plan checkout payment does not cover the subscription.', ['subscription_id' => $subscription->id, 'intent_id' => $command->intentId]);

            throw RuleViolation::invalid('The payment does not cover the subscription.', 'amount_minor');
        }

        $plan = $this->plans->find((int) $subscription->plan_id);
        if ($plan === null) {
            return false;
        }

        $now = now()->toDateTimeImmutable();
        $currentEnd = PlanSubscriptionRecord::query()
            ->where('user_id', $subscription->user_id)->where('plan_id', $plan->id)
            ->where('status', PlanSubscriptionRecord::ACTIVE)
            ->max('period_end');
        $period = SubscriptionPeriod::for($plan->billingInterval, $now, $currentEnd === null ? null : new DateTimeImmutable((string) $currentEnd));

        $subscription->forceFill([
            'status' => PlanSubscriptionRecord::ACTIVE,
            'period_start' => $period->start->format('Y-m-d'),
            'period_end' => $period->end->format('Y-m-d'),
            'last_intent_id' => $command->intentId,
            'activated_at' => $now,
        ])->save();

        if ($subscription->plan_change_request_id !== null) {
            $request = $this->requests->find((int) $subscription->plan_change_request_id, forUpdate: true);
            if ($request !== null && $request->isPending()) {
                $request->approveAfterPayment($now);
                $request->concludeDecision($this->upgrader->upgrade($request->userId, $plan->tierSlug), $now);
                $this->requests->save($request);
                $this->outbox->record(...$request->releaseEvents());
            }
        }

        $this->outbox->record(new PlanSubscriptionActivated((string) $subscription->id, null, [
            'subscription_id' => (string) $subscription->id,
            'member_id' => (int) $subscription->user_id,
            'plan_id' => $plan->id,
            'period_start' => $period->start->format('Y-m-d'),
            'period_end' => $period->end->format('Y-m-d'),
            'amount_minor' => (int) $subscription->amount_minor,
            'currency' => (string) $subscription->currency,
            'intent_id' => $command->intentId,
        ]));

        return true;
    }
}
