<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Queries;

use App\Models\User;
use Application\Governance\Proposals\Support\ProposalPresenter;
use Domain\Governance\Proposals\ProposalStatus;
use Illuminate\Database\Eloquent\Builder;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;
use Shared\Persistence\CaseInsensitiveLike;

final class ListProposalsHandler
{
    /** @return array{items: list<array<string, mixed>>, hasMore: bool} */
    public function __invoke(ListProposals $query): array
    {
        $viewer = User::query()->findOrFail($query->viewerId);
        $f = $query->filters;

        $rows = ProposalRecord::query()
            ->with('author:id,name')
            ->where(fn (Builder $q) => $q->where('status', '!=', ProposalStatus::Draft->value)->orWhere('author_id', $viewer->id))
            ->when(in_array($f['status'] ?? null, ProposalStatus::values(), true), fn (Builder $q) => $q->where('status', $f['status']))
            ->when(! empty($f['category']), fn (Builder $q) => $q->where('category', (string) $f['category']))
            ->when(! empty($f['sector']), fn (Builder $q) => $q->where('sector', (string) $f['sector']))
            ->when(! empty($f['mine']), fn (Builder $q) => $q->where('author_id', $viewer->id))
            ->when(! empty($f['supported']), fn (Builder $q) => $q->whereIn('id', fn ($s) => $s->select('proposal_id')->from('proposal_supports')->where('user_id', $viewer->id)))
            ->when(is_string($f['q'] ?? null) && trim($f['q']) !== '', function (Builder $q) use ($f): void {
                $term = CaseInsensitiveLike::contains(trim((string) $f['q']));
                $op = CaseInsensitiveLike::operator();
                $q->where(fn (Builder $w) => $w->where('title', $op, $term)->orWhere('problem', $op, $term));
            })
            ->when($query->beforeId !== null, fn (Builder $q) => $q->where('id', '<', $query->beforeId))
            ->orderByDesc('id')
            ->limit($query->limit + 1)
            ->get();

        $hasMore = $rows->count() > $query->limit;

        return [
            'items' => $rows->take($query->limit)->map(fn (ProposalRecord $p) => ProposalPresenter::summary($p))->values()->all(),
            'hasMore' => $hasMore,
        ];
    }
}
