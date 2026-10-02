<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

use App\Models\MembershipPlan;
use Illuminate\Support\Collection;

final class ListPlansHandler
{
    /** @return Collection<int, MembershipPlan> */
    public function __invoke(ListPlans $query): Collection
    {
        return MembershipPlan::query()
            ->when($query->activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }
}
