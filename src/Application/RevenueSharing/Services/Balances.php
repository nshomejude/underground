<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Services;

use Illuminate\Support\Facades\DB;

/** Allocated / settled / outstanding per beneficiary (outstanding = allocated - settled). */
final class Balances
{
    public function allocated(int $beneficiaryId, ?string $from, ?string $to, string $currency = 'XAF'): int
    {
        $q = DB::table('revenue_allocations')->where('beneficiary_id', $beneficiaryId)->where('currency', $currency);
        if ($from !== null) {
            $q->where('occurred_on', '>=', $from);
        }
        if ($to !== null) {
            $q->where('occurred_on', '<=', $to);
        }

        return (int) $q->sum('amount_minor');
    }

    public function settled(int $beneficiaryId, ?string $from, ?string $to, string $currency = 'XAF'): int
    {
        $q = DB::table('revenue_settlements')->where('beneficiary_id', $beneficiaryId)->where('currency', $currency);
        if ($from !== null) {
            $q->where('settled_on', '>=', $from);
        }
        if ($to !== null) {
            $q->where('settled_on', '<=', $to);
        }

        return (int) $q->sum('amount_minor');
    }

    /** Outstanding as of $asOf (null = all time). */
    public function outstanding(int $beneficiaryId, ?string $asOf, string $currency = 'XAF'): int
    {
        return $this->allocated($beneficiaryId, null, $asOf, $currency) - $this->settled($beneficiaryId, null, $asOf, $currency);
    }
}
