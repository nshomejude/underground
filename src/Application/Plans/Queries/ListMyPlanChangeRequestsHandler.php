<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

use App\Models\PlanChangeRequest;
use Shared\Api\CursorPaginator;

final class ListMyPlanChangeRequestsHandler
{
    /** @return array{data: list<PlanChangeRequest>, meta: array{limit: int, has_more: bool, next_cursor: ?string}} */
    public function __invoke(ListMyPlanChangeRequests $query): array
    {
        return CursorPaginator::paginate(
            PlanChangeRequest::query()->where('user_id', $query->userId)->with(['toPlan', 'fromPlan']),
            $query->cursor,
            $query->limit,
            descending: true,
        );
    }
}
