<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

use App\Models\User;
use Application\Investment\Support\FinancialPresenter;
use Application\Investment\Support\InvestmentAccess;
use Domain\Investment\Growth\GrowthMath;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Infrastructure\Investment\Models\FinancialReport;
use Shared\Api\StaffApiGuard;

final class CompanyGrowthHandler
{
    public const GROUPS = ['sector', 'region', 'size_band', 'company'];

    public function __construct(private readonly InvestmentAccess $access) {}

    /** @return array<string, mixed> */
    public function __invoke(CompanyGrowth $query): array
    {
        // Staff view (individual figures, no suppression) needs admin + 2FA, also through the API.
        $isStaff = StaffApiGuard::isStaff(User::query()->find($query->viewerId));

        if (! $isStaff && ! $this->access->isInvestor($query->viewerId)) {
            throw RuleViolation::forbidden('Growth analytics are available to FECAPME staff and approved partners.');
        }

        if (! in_array($query->groupBy, self::GROUPS, true)) {
            throw RuleViolation::invalid('Group by sector, region, size_band or company.', 'group_by');
        }

        if ($query->groupBy === 'company' && ! $isStaff) {
            throw RuleViolation::forbidden('Individual company figures are private to FECAPME staff.', 'group_by');
        }

        $suppress = $query->suppress || ! $isStaff;

        /** @var Collection<int, FinancialReport> $reports */
        $reports = FinancialReport::query()->whereIn('status', ['submitted', 'acknowledged'])->where('currency', 'XAF')->get();
        $years = $reports->pluck('fiscal_year')->unique()->sort()->values();
        $year = $query->year ?? (int) ($years->last() ?? now()->year - 1);

        $meta = ['group_by' => $query->groupBy, 'year' => $year, 'years' => $years->all(), 'currency' => 'XAF', 'suppressed_below' => $suppress ? CompanyGrowth::MIN_BUCKET : null];

        if ($query->groupBy === 'company') {
            return ['data' => $this->perCompany($reports), 'meta' => $meta];
        }

        $bucketOf = $this->bucketMap($query->groupBy);
        $byCompany = $reports->groupBy('company_id');
        $buckets = [];

        foreach ($byCompany as $companyId => $rows) {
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

            if ($suppress && $count < CompanyGrowth::MIN_BUCKET) {
                $data[] = ['bucket' => (string) $key, 'companies' => null, 'suppressed' => true];

                continue;
            }

            $revenues = array_values(array_filter(array_map(fn ($i) => $i['current']->revenue_minor, $items), 'is_int'));
            $pairs = array_values(array_filter($items, fn ($i) => $i['previous'] !== null && $i['previous']->revenue_minor !== null && $i['current']->revenue_minor !== null));
            $growths = array_values(array_filter(array_map(fn ($i) => GrowthMath::yoy($i['previous']->revenue_minor, $i['current']->revenue_minor), $pairs), fn ($g) => $g !== null));

            $data[] = [
                'bucket' => (string) $key,
                'companies' => $count,
                'suppressed' => false,
                'revenue_total_minor' => array_sum($revenues),
                'revenue_median_minor' => GrowthMath::median($revenues) === null ? null : (int) round(GrowthMath::median($revenues)),
                'net_profit_total_minor' => array_sum(array_map(fn ($i) => (int) $i['current']->net_profit_minor, $items)),
                'employees_total' => array_sum(array_map(fn ($i) => (int) $i['current']->employees, $items)),
                'exports_total_minor' => array_sum(array_map(fn ($i) => (int) $i['current']->exports_minor, $items)),
                'revenue_growth_pct' => GrowthMath::yoy(
                    $pairs === [] ? null : array_sum(array_map(fn ($i) => $i['previous']->revenue_minor, $pairs)),
                    $pairs === [] ? null : array_sum(array_map(fn ($i) => $i['current']->revenue_minor, $pairs)),
                ),
                'revenue_growth_median_pct' => GrowthMath::median($growths),
            ];
        }

        return ['data' => $data, 'meta' => $meta];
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

    /**
     * @param  Collection<int, FinancialReport>  $reports
     * @return list<array<string, mixed>>
     */
    private function perCompany(Collection $reports): array
    {
        $names = DB::table('companies')->whereIn('id', $reports->pluck('company_id')->unique())->get(['id', 'legal_name', 'trade_name'])->keyBy('id');
        $out = [];

        foreach ($reports->groupBy('company_id') as $companyId => $rows) {
            $trend = FinancialPresenter::trend($rows);
            $last = end($trend['series']) ?: null;
            $company = $names[$companyId] ?? null;

            $out[] = [
                'company_id' => (int) $companyId,
                'name' => $company === null ? null : ($company->trade_name ?: $company->legal_name),
                'series' => array_map(fn ($y, $p) => ['fiscal_year' => $y, 'revenue_minor' => $p['value'], 'yoy_pct' => $p['yoy']], array_keys($trend['series']), $trend['series']),
                'latest_yoy_pct' => $last['yoy'] ?? null,
                'cagr_pct' => $trend['cagr'],
            ];
        }

        return $out;
    }
}
