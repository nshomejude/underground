<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

use App\Models\User;
use Application\Investment\Support\FinancialPresenter;
use Application\Investment\Support\GrowthAggregator;
use Application\Investment\Support\GrowthSnapshots;
use Application\Investment\Support\InvestmentAccess;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Infrastructure\Investment\Models\FinancialReport;
use Shared\Api\StaffApiGuard;

final class CompanyGrowthHandler
{
    public const GROUPS = ['sector', 'region', 'size_band', 'company'];

    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly GrowthAggregator $aggregator,
        private readonly GrowthSnapshots $snapshots,
    ) {}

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

        $meta = ['group_by' => $query->groupBy, 'currency' => 'XAF'];

        // Partners: the scheduled, disclosure-controlled snapshot only (k-suppression, dominance, rounding).
        if (! $isStaff) {
            $snapshot = $this->snapshots->read($query->groupBy, $query->year);

            return ['data' => $snapshot['data'], 'meta' => $meta + [
                'year' => $snapshot['year'], 'years' => $snapshot['years'], 'suppressed_below' => CompanyGrowth::MIN_BUCKET,
                'dominance_pct' => (float) config('investment.growth.dominance_pct', 50),
                'rounded_to_minor' => (int) config('investment.growth.rounding_minor', 1_000_000),
                'snapshot_at' => $snapshot['snapshot_at'],
            ]];
        }

        // Staff: live and exact (suppression optional).
        $reports = $this->aggregator->reports();
        $years = $this->aggregator->years($reports);
        $year = $query->year ?? ($years === [] ? (int) now()->year - 1 : (int) end($years));
        $meta += ['year' => $year, 'years' => $years, 'suppressed_below' => $query->suppress ? CompanyGrowth::MIN_BUCKET : null];

        if ($query->groupBy === 'company') {
            return ['data' => $this->perCompany($reports), 'meta' => $meta];
        }

        return ['data' => $this->aggregator->buckets($query->groupBy, $year, $query->suppress, partner: false, reports: $reports), 'meta' => $meta];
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
