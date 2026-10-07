<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

use Application\Companies\Support\CompanyAccess;
use Application\Investment\Support\InvestmentAccess;
use Application\Investment\Support\OpportunityPresenter;
use Infrastructure\Investment\Models\InvestmentOpportunity;

final class ListMyOpportunitiesHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly CompanyAccess $companies,
        private readonly OpportunityPresenter $presenter,
    ) {}

    /** @return list<array<string, mixed>> */
    public function __invoke(ListMyOpportunities $query): array
    {
        $companyId = $this->access->myCompanyId($query->userId);
        $this->companies->view($companyId, $query->userId);

        return InvestmentOpportunity::query()->with('company')->where('company_id', $companyId)->orderByDesc('id')->get()
            ->map(fn (InvestmentOpportunity $o): array => $this->presenter->card($o) + [
                'is_hidden' => $o->is_hidden,
                'interests' => $o->interests()->count(),
                'pending_requests' => $o->interests()->where('access', 'requested')->count(),
            ])->all();
    }
}
