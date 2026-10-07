<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

use App\Models\Motion;
use Application\Governance\Support\MotionFilter;
use Illuminate\Support\LazyCollection;

final class ExportMotionsHandler
{
    /** @return LazyCollection<int, Motion> streamed in id order, 500 rows per query */
    public function __invoke(ExportMotions $query): LazyCollection
    {
        return MotionFilter::apply($query->filters)->withCount('votes')->lazyById(500);
    }
}
