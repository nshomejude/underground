<?php

declare(strict_types=1);

namespace Application\Fees\Queries;

use Application\Fees\Support\FeesGuard;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Shared\Api\CursorPaginator;

final class ListPrintRequestsHandler
{
    public function __construct(private readonly FeesGuard $guard) {}

    /** @return array{data: list<PrintRequestRecord>, meta: array<string, mixed>} */
    public function __invoke(ListPrintRequests $query): array
    {
        $this->guard->assertAdmin($query->actorId);

        return CursorPaginator::paginate(
            PrintRequestRecord::query()
                ->when($query->status !== null, fn ($q) => $q->where('status', $query->status))
                ->when($query->document !== null, fn ($q) => $q->where('document', $query->document))
                ->when($query->deliveryMethod !== null, fn ($q) => $q->where('delivery_method', $query->deliveryMethod)),
            $query->cursor,
            $query->limit,
            descending: true,
        );
    }
}
