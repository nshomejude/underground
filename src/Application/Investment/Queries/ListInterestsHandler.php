<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

use Application\Investment\Support\InvestmentAccess;
use Application\Investment\Support\OpportunityPresenter;
use Infrastructure\Investment\Models\InvestmentInterest;

final class ListInterestsHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly OpportunityPresenter $presenter,
    ) {}

    /** @return list<array<string, mixed>> */
    public function __invoke(ListInterests $query): array
    {
        if ($query->opportunityId === null) {
            return InvestmentInterest::query()->with('opportunity')->where('investor_id', $query->viewerId)->orderByDesc('id')->get()
                ->map(fn (InvestmentInterest $i): array => $this->presenter->interest($i) + ['opportunity_title' => $i->opportunity?->title])->all();
        }

        $opportunity = $this->access->view($query->opportunityId, $query->viewerId);

        if (! $this->access->canManage($opportunity, $query->viewerId)) {
            // Investors only ever see their own interest in a round.
            return InvestmentInterest::query()->where('opportunity_id', $opportunity->id)->where('investor_id', $query->viewerId)->get()
                ->map(fn (InvestmentInterest $i): array => $this->presenter->interest($i))->all();
        }

        return $opportunity->interests()->with('investor')->get()
            ->map(fn (InvestmentInterest $i): array => $this->presenter->interest($i, withInvestor: true))->all();
    }
}
