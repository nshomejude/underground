<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

use Infrastructure\Projects\Models\ProjectContribution;
use Infrastructure\Projects\ProjectsAccess;
use Shared\Api\CursorPaginator;

final class ListProjectContributionsHandler
{
    public function __construct(private readonly ProjectsAccess $access) {}

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    public function __invoke(ListProjectContributions $q): array
    {
        $project = $this->access->visible($q->project);

        return CursorPaginator::paginate(
            ProjectContribution::query()->where('project_id', $project->id)->where('status', 'confirmed'),
            $q->cursor, $q->limit, descending: true,
            map: fn (ProjectContribution $c): array => ProjectPresenter::contribution($c),
        );
    }
}
