<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

use Application\RevenueSharing\Services\RevenueShareAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Shared\Api\CursorPaginator;

final class ListAllocationsHandler
{
    public function __construct(private readonly RevenueShareAccess $access) {}

    /** @return array{data: list<mixed>, meta: array<string, mixed>} */
    public function __invoke(ListAllocations $query): array
    {
        $this->access->finance($query->actorId);

        return CursorPaginator::paginate(self::builder($query->filters), $query->cursor, $query->limit, 'id', true, self::row(...));
    }

    /** @param array<string, mixed> $f */
    public static function builder(array $f): Builder
    {
        $q = DB::table('revenue_allocations')->select('revenue_allocations.*')->addSelect(['beneficiary_code' => DB::table('revenue_beneficiaries')
            ->select('code')->whereColumn('revenue_beneficiaries.id', 'revenue_allocations.beneficiary_id')->limit(1)]);

        if (! empty($f['from'])) {
            $q->where('occurred_on', '>=', $f['from']);
        }
        if (! empty($f['to'])) {
            $q->where('occurred_on', '<=', $f['to']);
        }
        foreach (['purpose', 'channel', 'intent_id', 'kind'] as $key) {
            if (! empty($f[$key])) {
                $q->where($key, (string) $f[$key]);
            }
        }
        if (! empty($f['beneficiary'])) {
            $q->whereIn('beneficiary_id', DB::table('revenue_beneficiaries')->select('id')->where('code', (string) $f['beneficiary']));
        }
        if (isset($f['unmapped']) && $f['unmapped'] !== '' && $f['unmapped'] !== null) {
            $q->where('unmapped', filter_var($f['unmapped'], FILTER_VALIDATE_BOOL));
        }

        return $q;
    }

    /** @return array<string, mixed> */
    public static function row(object $a): array
    {
        return [
            'id' => (int) $a->id, 'kind' => (string) $a->kind, 'intent_id' => (string) $a->intent_id, 'purpose' => (string) $a->purpose,
            'channel' => (string) $a->channel, 'provider' => $a->provider, 'beneficiary' => (string) $a->beneficiary_code,
            'rule_id' => $a->rule_id === null ? null : (int) $a->rule_id, 'percent_bp' => (int) $a->percent_bp,
            'gross_minor' => (int) $a->gross_minor, 'amount_minor' => (int) $a->amount_minor, 'currency' => (string) $a->currency,
            'occurred_on' => substr((string) $a->occurred_on, 0, 10), 'unmapped' => (bool) $a->unmapped,
            'ledger_entry_id' => $a->ledger_entry_id === null ? null : (int) $a->ledger_entry_id, 'source_event_id' => (string) $a->source_event_id,
        ];
    }
}
