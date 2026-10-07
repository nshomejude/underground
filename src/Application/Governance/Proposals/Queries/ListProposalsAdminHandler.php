<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Queries;

use Application\Governance\Proposals\Support\ProposalStore;
use Domain\Governance\Proposals\ProposalStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;
use Shared\Persistence\CaseInsensitiveLike;

final class ListProposalsAdminHandler
{
    public function __construct(private readonly ProposalStore $store) {}

    public function __invoke(ListProposalsAdmin $query): LengthAwarePaginator
    {
        $this->store->admin($query->viewerId);
        $f = $query->filters;

        return ProposalRecord::query()
            ->with('author:id,name')
            ->where('status', '!=', ProposalStatus::Draft->value)
            ->when(in_array($f['status'] ?? null, ProposalStatus::values(), true), fn (Builder $q) => $q->where('status', $f['status']))
            ->when(! empty($f['category']), fn (Builder $q) => $q->where('category', (string) $f['category']))
            ->when(is_string($f['q'] ?? null) && trim($f['q']) !== '', fn (Builder $q) => $q->where('title', CaseInsensitiveLike::operator(), CaseInsensitiveLike::contains(trim((string) $f['q']))))
            ->orderByRaw("case when status = 'under_review' then 0 when status = 'submitted' then 1 when status = 'accepted_for_vote' then 2 else 3 end")
            ->orderByDesc('id')
            ->paginate(25);
    }
}
