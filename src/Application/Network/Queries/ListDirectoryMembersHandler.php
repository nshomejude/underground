<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\MemberProfile;
use Application\Network\Support\DirectoryReadModel;
use Application\Network\Support\ViewerStatus;
use Illuminate\Support\Collection;
use Shared\Api\CursorPaginator;

final class ListDirectoryMembersHandler
{
    public function __construct(
        private readonly DirectoryReadModel $directory,
        private readonly ViewerStatus $viewers,
    ) {}

    /** @return array{data: list<MemberProfile>, meta: array{limit: int, has_more: bool, next_cursor: ?string}} */
    public function __invoke(ListDirectoryMembers $query): array
    {
        $this->viewers->requireNetworkAccess($query->viewerId);

        $builder = $this->directory->applyFilters(
            $this->directory->listedFor($query->viewerId)->with('user'),
            $query->filters,
        );

        return CursorPaginator::paginate($builder, $query->cursor, $query->limit, descending: true);
    }
}
