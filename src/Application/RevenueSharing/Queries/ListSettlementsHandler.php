<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

use Application\RevenueSharing\Services\RevenueShareAccess;
use Illuminate\Support\Facades\DB;
use Shared\Api\CursorPaginator;

final class ListSettlementsHandler
{
    public function __construct(private readonly RevenueShareAccess $access) {}

    /** @return array{data: list<mixed>, meta: array<string, mixed>} */
    public function __invoke(ListSettlements $query): array
    {
        $viewer = $this->access->viewer($query->actorId);
        $f = $query->filters;

        $q = DB::table('revenue_settlements')->select('revenue_settlements.*')->addSelect(['beneficiary_code' => DB::table('revenue_beneficiaries')
            ->select('code')->whereColumn('revenue_beneficiaries.id', 'revenue_settlements.beneficiary_id')->limit(1)]);

        if ($viewer['beneficiary_id'] !== null) {
            $q->where('beneficiary_id', $viewer['beneficiary_id']);
        } elseif (! empty($f['beneficiary'])) {
            $q->whereIn('beneficiary_id', DB::table('revenue_beneficiaries')->select('id')->where('code', (string) $f['beneficiary']));
        }
        if (! empty($f['from'])) {
            $q->where('settled_on', '>=', $f['from']);
        }
        if (! empty($f['to'])) {
            $q->where('settled_on', '<=', $f['to']);
        }

        return CursorPaginator::paginate($q, $query->cursor, $query->limit, 'id', true, self::row(...));
    }

    /** @return array<string, mixed> */
    public static function row(object $s): array
    {
        return [
            'id' => (int) $s->id, 'beneficiary' => (string) $s->beneficiary_code, 'amount_minor' => (int) $s->amount_minor,
            'currency' => (string) $s->currency, 'settled_on' => substr((string) $s->settled_on, 0, 10), 'reference' => (string) $s->reference,
            'method' => (string) $s->method, 'has_proof' => $s->proof_path !== null, 'notes' => $s->notes,
            'ledger_entry_id' => $s->ledger_entry_id === null ? null : (int) $s->ledger_entry_id,
        ];
    }
}
