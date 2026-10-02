<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

use App\Models\MembershipPlan;
use App\Models\PlanChangeRequest;
use Application\Plans\PlanCatalog;
use Domain\Network\Access\MemberStandingReader;
use Domain\Network\Policies\NetworkAccessPolicy;

final class GetPlanComparisonHandler
{
    public function __construct(
        private readonly MemberStandingReader $members,
        private readonly NetworkAccessPolicy $policy,
        private readonly PlanCatalog $catalog,
    ) {}

    public function __invoke(GetPlanComparison $query): PlanComparison
    {
        $plans = MembershipPlan::query()->where('is_active', true)->orderBy('position')->orderBy('id')->get();
        $matrix = $this->catalog->matrix($plans);

        $standing = $query->viewerId !== null ? $this->members->standing($query->viewerId) : null;

        if ($standing === null) {
            return new PlanComparison($plans, 0, false, false, null, null, $matrix);
        }

        $current = $standing->tierSlug === null ? null : MembershipPlan::query()
            ->where('tier_slug', $standing->tierSlug)
            ->orderByDesc('is_active')
            ->orderBy('position')
            ->first();

        $pending = PlanChangeRequest::query()
            ->where('user_id', $standing->userId)
            ->where('status', 'pending')
            ->with('toPlan')
            ->latest('id')
            ->first();

        return new PlanComparison(
            plans: $plans,
            rank: $standing->tierRank,
            isMember: $standing->tierRank > 0,
            canRequest: $this->policy->canUseNetwork($standing),
            current: $current,
            pending: $pending,
            matrix: $matrix,
        );
    }
}
