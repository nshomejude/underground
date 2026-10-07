<?php

declare(strict_types=1);

namespace Application\Payments\Queries;

use Application\Payments\Support\PaymentPolicy;
use Illuminate\Support\Facades\DB;
use Shared\Api\CursorPaginator;

final readonly class ListReconciliationExceptionsHandler
{
    public function __construct(private PaymentPolicy $policy) {}

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    public function __invoke(ListReconciliationExceptions $query): array
    {
        $this->policy->authorizeFinance((string) $query->viewerId);

        $builder = DB::table('reconciliation_exceptions')
            ->when($query->status !== 'all', fn ($q) => $q->where('status', $query->status));

        return CursorPaginator::paginate($builder, $query->cursor, $query->limit, 'id', true, static fn (object $r): array => [
            'id' => (int) $r->id,
            'intent_id' => $r->intent_id,
            'provider' => (string) $r->provider,
            'kind' => (string) $r->kind,
            'details' => json_decode((string) $r->details, true) ?: [],
            'status' => (string) $r->status,
            'resolution_note' => $r->resolution_note,
            'resolved_at' => $r->resolved_at,
            'created_at' => $r->created_at,
        ]);
    }
}
