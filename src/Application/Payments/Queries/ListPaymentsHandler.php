<?php

declare(strict_types=1);

namespace Application\Payments\Queries;

use Application\Payments\Support\PaymentPolicy;
use Application\Payments\Support\PaymentPresenter;
use Illuminate\Support\Facades\DB;
use Shared\Api\CursorPaginator;

final readonly class ListPaymentsHandler
{
    public function __construct(private PaymentPolicy $policy) {}

    /** @return array{data: list<array<string, mixed>>, meta: array{limit: int, has_more: bool, next_cursor: ?string}} */
    public function __invoke(ListPayments $query): array
    {
        if ($query->payerId === null || $query->payerId !== $query->viewerId) {
            $this->policy->authorizeFinance((string) $query->viewerId);
        }

        $builder = DB::table('payment_intents')->select(PaymentPresenter::COLUMNS)
            ->when($query->payerId !== null, fn ($q) => $q->where('payer_user_id', $query->payerId))
            ->when($query->status !== null, fn ($q) => $q->where('status', $query->status))
            ->when($query->purpose !== null, fn ($q) => $q->where('purpose', $query->purpose));

        return CursorPaginator::paginate($builder, $query->cursor, $query->limit, 'id', true, PaymentPresenter::present(...));
    }
}
