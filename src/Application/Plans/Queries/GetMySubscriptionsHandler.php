<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

use Infrastructure\Persistence\Eloquent\Plans\PlanSubscriptionRecord;

final class GetMySubscriptionsHandler
{
    /** @return array{current: ?PlanSubscriptionRecord, history: list<PlanSubscriptionRecord>} */
    public function __invoke(GetMySubscriptions $query): array
    {
        $today = now()->format('Y-m-d');

        $history = PlanSubscriptionRecord::query()->with('plan')
            ->where('user_id', $query->userId)
            ->whereIn('status', [PlanSubscriptionRecord::ACTIVE, PlanSubscriptionRecord::EXPIRED])
            ->orderByDesc('period_end')->orderByDesc('id')
            ->limit(50)->get();

        $current = $history->first(fn (PlanSubscriptionRecord $s) => $s->status === PlanSubscriptionRecord::ACTIVE
            && $s->period_start->format('Y-m-d') <= $today && $s->period_end->format('Y-m-d') >= $today);

        return ['current' => $current, 'history' => $history->values()->all()];
    }
}
