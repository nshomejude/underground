<?php

declare(strict_types=1);

namespace Application\Benefits\Queries;

use Application\Benefits\Support\BenefitPresenter;
use Infrastructure\Benefits\Models\Voucher;
use Shared\Api\CursorPaginator;

final class ListMyVouchersHandler
{
    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    public function __invoke(ListMyVouchers $query): array
    {
        return CursorPaginator::paginate(
            Voucher::query()->with('benefit.partner')->where('user_id', $query->memberId),
            $query->cursor,
            $query->limit,
            descending: true,
            map: static fn (Voucher $v): array => BenefitPresenter::voucher($v),
        );
    }
}
