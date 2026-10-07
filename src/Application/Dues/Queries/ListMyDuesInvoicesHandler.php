<?php

declare(strict_types=1);

namespace Application\Dues\Queries;

use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;
use Shared\Api\CursorPaginator;

final class ListMyDuesInvoicesHandler
{
    /** @return array{data: list<DuesInvoiceRecord>, meta: array{limit: int, has_more: bool, next_cursor: ?string}} */
    public function __invoke(ListMyDuesInvoices $query): array
    {
        return CursorPaginator::paginate(
            DuesInvoiceRecord::query()->where('user_id', $query->userId),
            $query->cursor,
            $query->limit,
            descending: true,
        );
    }
}
