<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Queries;

use App\Models\User;
use Application\Governance\Proposals\Support\ProposalPresenter;
use Application\Governance\Proposals\Support\ProposalStore;
use Domain\Governance\Proposals\ProposalRuleViolation;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;

final class GetProposalHandler
{
    public function __construct(private readonly ProposalStore $store) {}

    /** @return array<string, mixed> */
    public function __invoke(GetProposal $query): array
    {
        $viewer = User::query()->findOrFail($query->viewerId);
        $proposal = ProposalRecord::query()->with('author:id,name')->find($query->proposalId);

        if ($proposal === null || ! $proposal->toDomain()->isVisibleTo((int) $viewer->id, (bool) $viewer->is_admin)) {
            throw ProposalRuleViolation::notFound();
        }

        $supported = $proposal->supports()->where('user_id', $viewer->id)->exists();

        return ProposalPresenter::detail($proposal, $viewer, $supported, $this->store->supportThreshold());
    }
}
