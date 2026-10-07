<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

use Infrastructure\Projects\Models\ProjectExpense;
use Infrastructure\Projects\ProjectsAccess;
use Shared\Api\CursorPaginator;

final class ListProjectExpensesHandler
{
    public function __construct(private readonly ProjectsAccess $access) {}

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    public function __invoke(ListProjectExpenses $q): array
    {
        $project = $this->access->visible($q->project);

        return CursorPaginator::paginate(
            ProjectExpense::query()->where('project_id', $project->id)->where('status', 'recorded'),
            $q->cursor, $q->limit, descending: true,
            map: fn (ProjectExpense $e): array => ProjectPresenter::expense($e),
        );
    }
}
