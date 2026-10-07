<?php

declare(strict_types=1);

namespace Application\Dues\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;

final class ListDuesInvoicesHandler
{
    /** @return LengthAwarePaginator<int, DuesInvoiceRecord> */
    public function __invoke(ListDuesInvoices $query): LengthAwarePaginator
    {
        return self::filtered($query)->with('user')->orderByDesc('id')->paginate($query->perPage)->withQueryString();
    }

    /** @return Builder<DuesInvoiceRecord> */
    public static function filtered(ListDuesInvoices $query): Builder
    {
        $today = now()->format('Y-m-d');

        return DuesInvoiceRecord::query()
            ->when($query->year !== null, fn (Builder $q) => $q->where('year', $query->year))
            ->when($query->status === 'overdue', fn (Builder $q) => $q->where('status', 'issued')->where('due_date', '<', $today))
            ->when($query->status === 'issued', fn (Builder $q) => $q->where('status', 'issued')->where('due_date', '>=', $today))
            ->when(in_array($query->status, ['paid', 'waived'], true), fn (Builder $q) => $q->where('status', $query->status));
    }
}
