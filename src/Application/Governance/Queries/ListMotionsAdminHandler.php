<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

use Application\Governance\Support\MotionFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListMotionsAdminHandler
{
    public function __invoke(ListMotionsAdmin $query): LengthAwarePaginator
    {
        return MotionFilter::apply($query->filters)->withCount('votes')->with('creator:id,name')->latest('id')->paginate($query->perPage);
    }
}
