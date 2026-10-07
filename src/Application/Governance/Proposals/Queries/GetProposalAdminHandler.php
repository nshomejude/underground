<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Queries;

use Application\Governance\Proposals\Support\ProposalStore;
use Domain\Governance\Proposals\ProposalRuleViolation;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;

final class GetProposalAdminHandler
{
    public function __construct(private readonly ProposalStore $store) {}

    /** @return array<string, mixed> view data */
    public function __invoke(GetProposalAdmin $query): array
    {
        $this->store->admin($query->viewerId);

        $proposal = ProposalRecord::query()->with(['author:id,name,email', 'reviewer:id,name', 'motion:id,title,status'])->find($query->proposalId);
        if ($proposal === null) {
            throw ProposalRuleViolation::notFound();
        }

        return [
            'proposal' => $proposal,
            'supporters' => $proposal->supports()->with('user:id,name')->latest('id')->limit(200)->get(),
            'comments' => $proposal->comments()->with('user:id,name')->orderBy('id')->get(),
            'history' => $proposal->history()->with('actor:id,name')->orderByDesc('id')->get(),
            'threshold' => $this->store->supportThreshold(),
            'motionDefaults' => (array) config('proposals.motion_defaults', []),
        ];
    }
}
