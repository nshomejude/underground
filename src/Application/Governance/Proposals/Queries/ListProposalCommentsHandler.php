<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Queries;

use App\Models\User;
use Application\Governance\Proposals\Support\ProposalPresenter;
use Domain\Governance\Proposals\ProposalRuleViolation;
use Infrastructure\Governance\Proposals\Models\ProposalCommentRecord;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;

final class ListProposalCommentsHandler
{
    /** @return array{items: list<array<string, mixed>>, hasMore: bool} */
    public function __invoke(ListProposalComments $query): array
    {
        $viewer = User::query()->findOrFail($query->viewerId);
        $proposal = ProposalRecord::query()->find($query->proposalId);

        if ($proposal === null || ! $proposal->toDomain()->isVisibleTo((int) $viewer->id, (bool) $viewer->is_admin)) {
            throw ProposalRuleViolation::notFound();
        }

        $rows = ProposalCommentRecord::query()
            ->with('user:id,name')
            ->where('proposal_id', $proposal->id)
            ->when($query->afterId !== null, fn ($q) => $q->where('id', '>', $query->afterId))
            ->orderBy('id')
            ->limit($query->limit + 1)
            ->get();

        return [
            'items' => $rows->take($query->limit)->map(fn (ProposalCommentRecord $c) => ProposalPresenter::comment($c, $viewer))->values()->all(),
            'hasMore' => $rows->count() > $query->limit,
        ];
    }
}
