<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

use Application\Network\Support\ViewerStatus;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\DealRecord;
use Shared\Api\CursorPaginator;

final class ListDealsHandler
{
    public function __construct(private readonly ViewerStatus $viewers) {}

    /** @return array{data: list<DealRecord>, meta: array<string, mixed>} */
    public function __invoke(ListDeals $query): array
    {
        $this->viewers->requireNetworkAccess($query->viewerId);

        $builder = DealRecord::query()->with(['owner.profile', 'counterparty.profile'])->involving($query->viewerId);
        if ($query->stage !== null && $query->stage !== '') {
            $builder->where('stage', $query->stage);
        }

        return CursorPaginator::paginate($builder, $query->cursor, $query->limit, descending: true);
    }
}
