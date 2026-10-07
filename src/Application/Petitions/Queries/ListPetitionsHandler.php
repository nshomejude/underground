<?php

declare(strict_types=1);

namespace Application\Petitions\Queries;

use Domain\Petitions\PetitionStatus;
use Infrastructure\Petitions\Models\PetitionModel;
use Shared\Api\CursorPaginator;
use Shared\Persistence\CaseInsensitiveLike;

final class ListPetitionsHandler
{
    /** @return array{data: list<PetitionModel>, meta: array<string, mixed>} */
    public function __invoke(ListPetitions $query): array
    {
        $builder = PetitionModel::query();

        if ($query->mine && $query->viewerId !== null) {
            $builder->where('created_by', $query->viewerId);
        } elseif (! $query->admin) {
            $builder->whereIn('status', PetitionStatus::public());
        }

        if ($query->status !== null && PetitionStatus::tryFrom($query->status) !== null) {
            $builder->where('status', $query->status);
        }

        if ($query->search !== null && trim($query->search) !== '') {
            $builder->where('title', CaseInsensitiveLike::operator(), CaseInsensitiveLike::contains(trim($query->search)));
        }

        return CursorPaginator::paginate($builder, $query->cursor, $query->limit, 'id', descending: true);
    }
}
