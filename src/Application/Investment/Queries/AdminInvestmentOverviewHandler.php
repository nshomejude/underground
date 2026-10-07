<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

use Application\Investment\Support\InvestmentAccess;
use Application\Investment\Support\OpportunityPresenter;
use Illuminate\Support\Facades\DB;
use Infrastructure\Investment\Models\InvestmentOpportunity;
use Infrastructure\Investment\Models\InvestorProfile;

final class AdminInvestmentOverviewHandler
{
    public function __construct(
        private readonly InvestmentAccess $access,
        private readonly OpportunityPresenter $presenter,
    ) {}

    /** @return array{opportunities: list<array<string, mixed>>, investors: list<array<string, mixed>>, activity: list<object>} */
    public function __invoke(AdminInvestmentOverview $query): array
    {
        $this->access->adminOnly($query->actorId);

        return [
            'opportunities' => InvestmentOpportunity::query()->with('company')->orderByDesc('id')->limit(200)->get()
                ->map(fn (InvestmentOpportunity $o): array => $this->presenter->card($o) + [
                    'is_hidden' => $o->is_hidden, 'moderation_note' => $o->moderation_note, 'interests' => $o->interests()->count(),
                ])->all(),
            'investors' => InvestorProfile::query()->with('user')
                ->when($query->investorStatus !== null, fn ($q) => $q->where('status', $query->investorStatus))
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(200)->get()
                ->map(fn (InvestorProfile $p): array => [
                    'user_id' => $p->user_id, 'name' => $p->user?->name, 'email' => $p->user?->email, 'organisation' => $p->organisation,
                    'kind' => $p->kind, 'bio' => $p->bio, 'status' => $p->status, 'reviewed_at' => $p->reviewed_at?->toDateString(),
                ])->all(),
            'activity' => DB::table('investment_activity')->leftJoin('users', 'users.id', '=', 'investment_activity.actor_id')
                ->orderByDesc('investment_activity.id')->limit(50)
                ->get(['investment_activity.*', 'users.name as actor_name'])->all(),
        ];
    }
}
