<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

use App\Models\Motion;
use Application\Governance\Support\MotionFilter;
use Illuminate\Support\Collection;

final class ExportMotionsHandler
{
    /** @return Collection<int, Motion> */
    public function __invoke(ExportMotions $query): Collection
    {
        return MotionFilter::apply($query->filters)->withCount('votes')->orderBy('id')->get();
    }
}
