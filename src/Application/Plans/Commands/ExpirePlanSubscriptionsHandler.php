<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

use Infrastructure\Persistence\Eloquent\Plans\PlanSubscriptionRecord;

final class ExpirePlanSubscriptionsHandler
{
    public function __invoke(ExpirePlanSubscriptions $command): int
    {
        return PlanSubscriptionRecord::query()
            ->where('status', PlanSubscriptionRecord::ACTIVE)
            ->where('period_end', '<', now()->format('Y-m-d'))
            ->update(['status' => PlanSubscriptionRecord::EXPIRED, 'updated_at' => now()]);
    }
}
