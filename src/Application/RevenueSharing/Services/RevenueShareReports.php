<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Services;

use Domain\RevenueSharing\SplitCalculator;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Read models: period summary, breakdowns, beneficiary statements. Amounts are integer XAF. */
final class RevenueShareReports
{
    public function __construct(private readonly SplitRules $rules, private readonly Balances $balances) {}

    /**
     * @param  ?int  $onlyBeneficiary  restricts per-beneficiary figures (operator view)
     * @return array<string, mixed>
     */
    public function summary(string $from, string $to, ?int $onlyBeneficiary = null, string $currency = 'XAF'): array
    {
        $beneficiaries = $this->rules->beneficiaries();
        $residual = $this->residualId($beneficiaries);
        $period = fn (): Builder => DB::table('revenue_allocations')->where('currency', $currency)->whereBetween('occurred_on', [$from, $to]);

        // gross is repeated on every beneficiary row: count it once, on the residual beneficiary's rows.
        $collected = (int) $period()->where('beneficiary_id', $residual)->where('kind', 'allocation')->sum('gross_minor');
        $refunded = -(int) $period()->where('beneficiary_id', $residual)->where('kind', 'reversal')->sum('gross_minor');

        $rows = [];
        foreach ($beneficiaries as $b) {
            if ($onlyBeneficiary !== null && $b['id'] !== $onlyBeneficiary) {
                continue;
            }
            $allocated = $this->balances->allocated($b['id'], $from, $to, $currency);
            $settled = $this->balances->settled($b['id'], $from, $to, $currency);
            $rows[] = [
                'beneficiary' => $b['code'], 'name' => $b['name'], 'is_residual' => $b['is_residual'],
                'share_minor' => $allocated, 'settled_minor' => $settled,
                // Only beneficiaries paid out by transfer carry a balance; FECAPME keeps its share in its own accounts.
                'outstanding_minor' => $b['payable_account'] === null ? 0 : $this->balances->outstanding($b['id'], $to, $currency),
            ];
        }

        return [
            'period' => ['from' => $from, 'to' => $to], 'currency' => $currency,
            'collected_minor' => $collected, 'refunded_minor' => $refunded, 'net_collected_minor' => $collected - $refunded,
            'beneficiaries' => $rows,
            'by_purpose' => $this->breakdown('purpose', $from, $to, $currency, $beneficiaries, $onlyBeneficiary),
            'by_channel' => $this->breakdown('channel', $from, $to, $currency, $beneficiaries, $onlyBeneficiary),
            'unmapped_payments' => (int) $period()->where('beneficiary_id', $residual)->where('unmapped', true)->where('kind', 'allocation')->count(),
        ];
    }

    /**
     * @param  list<array{id: int, code: string}>  $beneficiaries
     * @return list<array<string, mixed>>
     */
    private function breakdown(string $by, string $from, string $to, string $currency, array $beneficiaries, ?int $only): array
    {
        $raw = DB::table('revenue_allocations')->where('currency', $currency)->whereBetween('occurred_on', [$from, $to])
            ->groupBy($by, 'beneficiary_id')->orderBy($by)
            ->selectRaw("{$by} as k, beneficiary_id, COALESCE(SUM(amount_minor),0) as share, COALESCE(SUM(gross_minor),0) as gross, COUNT(*) as n")
            ->get();
        $residual = $this->residualId($beneficiaries);
        $codes = array_column($beneficiaries, 'code', 'id');
        $out = [];

        foreach ($raw as $r) {
            $key = (string) $r->k;
            $out[$key] ??= ['key' => $key, 'label' => $by === 'purpose' ? $this->purposeLabel($key) : self::channelLabel($key), 'gross_minor' => 0, 'payments' => 0];
            if ((int) $r->beneficiary_id === $residual) {
                $out[$key]['gross_minor'] = (int) $r->gross;
                $out[$key]['payments'] = (int) $r->n;
            }
            if ($only === null || (int) $r->beneficiary_id === $only) {
                $out[$key][$codes[(int) $r->beneficiary_id].'_minor'] = (int) $r->share;
            }
        }

        return array_values($out);
    }

    /**
     * Statement of one beneficiary over a period: opening balance, daily allocations
     * per purpose (aggregated, no member data), settlements, closing balance.
     *
     * @return array<string, mixed>
     */
    public function statement(string $code, string $from, string $to, string $currency = 'XAF'): array
    {
        $b = collect($this->rules->beneficiaries())->firstWhere('code', $code) ?? throw RuleViolation::notFound('No such beneficiary.');
        $day = date('Y-m-d', strtotime($from.' -1 day'));
        $opening = $this->balances->outstanding($b['id'], $day, $currency);

        $lines = [];
        foreach (DB::table('revenue_allocations')->where('beneficiary_id', $b['id'])->where('currency', $currency)
            ->whereBetween('occurred_on', [$from, $to])->groupBy('occurred_on', 'purpose', 'kind', 'percent_bp')
            ->orderBy('occurred_on')->orderBy('purpose')
            ->selectRaw('occurred_on, purpose, kind, percent_bp, COUNT(*) as n, COALESCE(SUM(gross_minor),0) as gross, COALESCE(SUM(amount_minor),0) as share')
            ->get() as $r) {
            $lines[] = [
                'date' => substr((string) $r->occurred_on, 0, 10),
                'description' => sprintf('%s %s (%d paiement%s, %s %%)', $r->kind === 'reversal' ? 'Remboursement' : 'Quote-part', $this->purposeLabel((string) $r->purpose),
                    (int) $r->n, (int) $r->n > 1 ? 's' : '', SplitCalculator::bpToPercent((int) $r->percent_bp)),
                'gross_minor' => (int) $r->gross, 'credit_minor' => max((int) $r->share, 0), 'debit_minor' => max(-(int) $r->share, 0), 'sort' => 0,
            ];
        }
        foreach (DB::table('revenue_settlements')->where('beneficiary_id', $b['id'])->where('currency', $currency)
            ->whereBetween('settled_on', [$from, $to])->orderBy('settled_on')->orderBy('id')->get() as $s) {
            $lines[] = [
                'date' => substr((string) $s->settled_on, 0, 10),
                'description' => sprintf('Reversement %s - réf. %s', strtoupper((string) $s->method), $s->reference),
                'gross_minor' => 0, 'credit_minor' => 0, 'debit_minor' => (int) $s->amount_minor, 'sort' => 1, 'settlement_id' => (int) $s->id,
            ];
        }
        usort($lines, static fn (array $a, array $c): int => [$a['date'], $a['sort']] <=> [$c['date'], $c['sort']]);

        $balance = $opening;
        foreach ($lines as &$line) {
            $balance += $line['credit_minor'] - $line['debit_minor'];
            $line['balance_minor'] = $balance;
            unset($line['sort']);
        }
        unset($line);

        return [
            'beneficiary' => ['code' => $b['code'], 'name' => $b['name']], 'period' => ['from' => $from, 'to' => $to], 'currency' => $currency,
            'opening_minor' => $opening, 'lines' => $lines,
            'allocated_minor' => array_sum(array_column($lines, 'credit_minor')) - array_sum(array_map(static fn ($l) => isset($l['settlement_id']) ? 0 : $l['debit_minor'], $lines)),
            'settled_minor' => $this->balances->settled($b['id'], $from, $to, $currency),
            'closing_minor' => $balance,
        ];
    }

    public function purposeLabel(string $purpose): string
    {
        return (string) (config("revenue_share.purpose_labels.{$purpose}") ?? $purpose);
    }

    public static function channelLabel(string $channel): string
    {
        return ['mtn' => 'MTN Mobile Money', 'orange' => 'Orange Money', 'manual' => 'Manuel (banque / caisse)'][$channel] ?? $channel;
    }

    /** @param list<array{id: int, is_residual: bool}> $beneficiaries */
    private function residualId(array $beneficiaries): int
    {
        foreach ($beneficiaries as $b) {
            if ($b['is_residual']) {
                return $b['id'];
            }
        }

        return 0;
    }
}
