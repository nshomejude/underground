<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

use App\Models\PlanChangeRequest;
use Illuminate\Support\Collection;

final class ListPlanChangeRequestsHandler
{
    /** @return Collection<int, PlanChangeRequest> */
    public function __invoke(ListPlanChangeRequests $query): Collection
    {
        return PlanChangeRequest::query()
            ->with(['user', 'toPlan', 'fromPlan'])
            ->when(in_array($query->status, ['pending', 'approved', 'declined', 'withdrawn'], true), fn ($q) => $q->where('status', $query->status))
            ->latest('id')
            ->get();
    }
}
