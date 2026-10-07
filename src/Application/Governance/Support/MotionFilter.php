<?php

declare(strict_types=1);

namespace Application\Governance\Support;

use App\Models\Motion;
use Illuminate\Database\Eloquent\Builder;
use Shared\Persistence\CaseInsensitiveLike;

/** Admin list/export filters: status, kind and a title search. */
final class MotionFilter
{
    /** @param array<string, mixed> $filters */
    public static function apply(array $filters): Builder
    {
        $status = (string) ($filters['status'] ?? '');
        $kind = (string) ($filters['kind'] ?? '');
        $q = (string) ($filters['q'] ?? '');

        return Motion::query()
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($kind !== '', fn ($query) => $query->where('kind', $kind))
            ->when($q !== '', fn ($query) => $query->where('title', CaseInsensitiveLike::operator(), CaseInsensitiveLike::contains($q)));
    }
}
