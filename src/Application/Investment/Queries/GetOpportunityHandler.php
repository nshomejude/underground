<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

use Application\Investment\Support\InvestmentAccess;
use Application\Investment\Support\OpportunityPresenter;
use Illuminate\Support\Facades\DB;
use Infrastructure\Investment\Models\InvestmentInterest;

final class GetOpportunityHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly OpportunityPresenter $presenter,
    ) {}

    /** @return array<string, mixed> */
    public function __invoke(GetOpportunity $query): array
    {
        $opportunity = $this->access->view($query->opportunityId, $query->viewerId);

        return $this->presenter->detail($opportunity, [
            'data_room' => $this->access->canOpenDataRoom($opportunity, $query->viewerId),
            'manager' => $this->access->canManage($opportunity, $query->viewerId),
            'interest' => InvestmentInterest::query()->where('opportunity_id', $opportunity->id)->where('investor_id', $query->viewerId)->first(),
            'following' => DB::table('investment_follows')->where('opportunity_id', $opportunity->id)->where('user_id', $query->viewerId)->exists(),
        ]) + [
            'viewer' => [
                'is_investor' => $this->access->isInvestor($query->viewerId),
                'can_manage' => $this->access->canManage($opportunity, $query->viewerId),
            ],
        ];
    }
}
