<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

use Infrastructure\Persistence\Eloquent\Plans\PlanSubscriptionRecord;

final class FailPlanCheckoutHandler
{
    public function __invoke(FailPlanCheckout $command): void
    {
        PlanSubscriptionRecord::query()
            ->whereKey($command->subscriptionId)
            ->where('status', PlanSubscriptionRecord::PENDING)
            ->where('last_intent_id', $command->intentId)
            ->update(['status' => PlanSubscriptionRecord::FAILED, 'updated_at' => now()]);
    }
}
