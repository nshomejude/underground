<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

use Infrastructure\Projects\Models\FundedProject;
use Shared\Api\CursorPaginator;

final class ListPublicProjectsHandler
{
    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    public function __invoke(ListPublicProjects $q): array
    {
        return CursorPaginator::paginate(FundedProject::query()->visible(), $q->cursor, $q->limit,
            map: fn (FundedProject $p): array => ProjectPresenter::summary($p));
    }
}
