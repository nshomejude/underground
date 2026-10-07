<?php

declare(strict_types=1);

namespace Application\Investment\Support;

use Application\Investment\Queries\CompanyGrowth;
use Domain\Investment\Growth\GrowthMath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Infrastructure\Investment\Models\FinancialReport;

/**
 * Bucketed growth aggregates over submitted/acknowledged XAF reports.
 *
 * Partner mode (served to investors through the scheduled snapshot) applies every disclosure
 * control: k-suppression (< CompanyGrowth::MIN_BUCKET), a dominance rule (no single company above
 * investment.growth.dominance_pct of the bucket's revenue or absolute net profit) and rounding of
 * totals and medians. Staff modes are live and exact.
 */
final class GrowthAggregator
{
    /** @return Collection<int, FinancialReport> */
    public function reports(): Collection
    {
        return FinancialReport::query()->whereIn('status', ['submitted', 'acknowledged'])->where('currency', 'XAF')->get();
    }

    /** @return list<int> */
    public function years(?Collection $reports = null): array
    {
        return ($reports ?? $this->reports())->pluck('fiscal_year')->unique()->sort()->values()->map(fn ($y) => (int) $y)->all();
    }

    /**
     * @param  Collection<int, FinancialReport>|null  $reports
     * @return list<array<string, mixed>>
     */
    public function buckets(string $groupBy, int $year, bool $suppress, bool $partner, ?Collection $reports = null): array
    {
        $reports ??= $this->reports();
        $bucketOf = $this->bucketMap($groupBy);
        $buckets = [];

        foreach ($reports->groupBy('company_id') as $companyId => $rows) {
            $current = $rows->firstWhere('fiscal_year', $year);
            if ($current === null) {
                continue;
            }

            $previous = $rows->firstWhere('fiscal_year', $year - 1);
            $key = $bucketOf[(int) $companyId] ?? 'unknown';
            $buckets[$key][] = ['current' => $current, 'previous' => $previous];
        }

        ksort($buckets);
        $data = [];

        foreach ($buckets as $key => $items) {
            $count = count($items);

            if (($suppress || $partner) && $count < CompanyGrowth::MIN_BUCKET) {
                $data[] = ['bucket' => (string) $key, 'companies' => null, 'suppressed' => true];

                continue;
            }

            $revenues = array_values(array_filter(array_map(fn ($i) => $i['current']->revenue_minor, $items), 'is_int'));
            $profits = array_map(fn ($i) => (int) $i['current']->net_profit_minor, $items);

            if ($partner && ($this->dominated($revenues) || $this->dominated(array_map('abs', $profits)))) {
                $data[] = ['bucket' => (string) $key, 'companies' => null, 'suppressed' => true];

                continue;
            }

            $pairs = array_values(array_filter($items, fn ($i) => $i['previous'] !== null && $i['previous']->revenue_minor !== null && $i['current']->revenue_minor !== null));
            $growths = array_values(array_filter(array_map(fn ($i) => GrowthMath::yoy($i['previous']->revenue_minor, $i['current']->revenue_minor), $pairs), fn ($g) => $g !== null));
            $median = GrowthMath::median($revenues);

            $row = [
                'bucket' => (string) $key,
                'companies' => $count,
                'suppressed' => false,
                'revenue_total_minor' => array_sum($revenues),
                'revenue_median_minor' => $median === null ? null : (int) round($median),
                'net_profit_total_minor' => array_sum($profits),
                'employees_total' => array_sum(array_map(fn ($i) => (int) $i['current']->employees, $items)),
                'exports_total_minor' => array_sum(array_map(fn ($i) => (int) $i['current']->exports_minor, $items)),
                'revenue_growth_pct' => GrowthMath::yoy(
                    $pairs === [] ? null : array_sum(array_map(fn ($i) => $i['previous']->revenue_minor, $pairs)),
                    $pairs === [] ? null : array_sum(array_map(fn ($i) => $i['current']->revenue_minor, $pairs)),
                ),
                'revenue_growth_median_pct' => GrowthMath::median($growths),
            ];

            $data[] = $partner ? $this->rounded($row) : $row;
        }

        return $data;
    }

    /** @param list<int> $values */
    private function dominated(array $values): bool
    {
        $total = array_sum($values);
        if ($total <= 0) {
            return false;
        }

        return max($values) * 100 > $total * (float) config('investment.growth.dominance_pct', 50);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function rounded(array $row): array
    {
        $unit = max(1, (int) config('investment.growth.rounding_minor', 1_000_000));
        $people = max(1, (int) config('investment.growth.rounding_employees', 10));
        $round = static fn (?int $v, int $step): ?int => $v === null ? null : (int) (round($v / $step) * $step);

        foreach (['revenue_total_minor', 'revenue_median_minor', 'net_profit_total_minor', 'exports_total_minor'] as $k) {
            $row[$k] = $round($row[$k], $unit);
        }
        $row['employees_total'] = $round($row['employees_total'], $people);

        return $row;
    }

    /**
     * company_id => bucket key (primary sector slug, region or size band).
     *
     * @return array<int, string>
     */
    private function bucketMap(string $groupBy): array
    {
        if ($groupBy === 'sector') {
            $rows = DB::table('company_sector')->join('sectors', 'sectors.id', '=', 'company_sector.sector_id')
                ->orderByDesc('company_sector.is_primary')->orderBy('company_sector.id')
                ->get(['company_sector.company_id', 'sectors.slug']);
            $map = [];
            foreach ($rows as $row) {
                $map[(int) $row->company_id] ??= (string) $row->slug;
            }

            return $map;
        }

        return DB::table('companies')->whereNotNull($groupBy)->pluck($groupBy, 'id')->map(fn ($v) => (string) $v)->all();
    }
}
