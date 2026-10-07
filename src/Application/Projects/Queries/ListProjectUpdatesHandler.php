<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

use Infrastructure\Projects\Models\ProjectUpdate;
use Infrastructure\Projects\ProjectsAccess;
use Shared\Api\CursorPaginator;

final class ListProjectUpdatesHandler
{
    public function __construct(private readonly ProjectsAccess $access) {}

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    public function __invoke(ListProjectUpdates $q): array
    {
        $project = $this->access->visible($q->project);

        return CursorPaginator::paginate(
            ProjectUpdate::query()->with('attachments')->where('project_id', $project->id)->whereNotNull('published_at'),
            $q->cursor, $q->limit, descending: true,
            map: fn (ProjectUpdate $u): array => ProjectPresenter::update($u),
        );
    }
}
