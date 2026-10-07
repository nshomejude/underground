<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

use Application\Investment\Support\FinancialPresenter;
use Application\Investment\Support\InvestmentAccess;
use Infrastructure\Investment\Models\FinancialReport;

final class AdminListFinancialsHandler
{
    public function __construct(private readonly InvestmentAccess $access) {}

    /** @return list<array<string, mixed>> */
    public function __invoke(AdminListFinancials $query): array
    {
        $this->access->financeOnly($query->actorId);

        return FinancialReport::query()->with(['company', 'revisions'])
            ->where('status', '!=', 'draft')
            ->when($query->year !== null, fn ($q) => $q->where('fiscal_year', $query->year))
            ->when($query->status !== null, fn ($q) => $q->where('status', $query->status))
            ->orderByDesc('fiscal_year')->orderByDesc('id')->limit(500)->get()
            ->map(fn (FinancialReport $r): array => FinancialPresenter::report($r, withRevisions: true) + [
                'company_name' => $r->company?->displayName(),
                'region' => $r->company?->region,
                'size_band' => $r->company?->size_band,
            ])->all();
    }
}
