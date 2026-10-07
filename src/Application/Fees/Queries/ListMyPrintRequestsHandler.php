<?php

declare(strict_types=1);

namespace Application\Fees\Queries;

use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Shared\Api\CursorPaginator;

final class ListMyPrintRequestsHandler
{
    /** @return array{data: list<PrintRequestRecord>, meta: array<string, mixed>} */
    public function __invoke(ListMyPrintRequests $query): array
    {
        return CursorPaginator::paginate(
            PrintRequestRecord::query()->where('user_id', $query->userId),
            $query->cursor,
            $query->limit,
            descending: true,
        );
    }
}
