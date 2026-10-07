<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

use Application\Network\Opportunities\Support\OpportunityAccess;
use Application\Network\Support\ViewerStatus;
use Domain\Network\Opportunities\OpportunityRules;
use Illuminate\Database\Eloquent\Builder;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityRecord;
use Shared\Api\CursorPaginator;
use Shared\Persistence\CaseInsensitiveLike;

final class ListOpportunitiesHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly OpportunityAccess $access,
    ) {}

    /** @return array{data: list<OpportunityRecord>, meta: array<string, mixed>} */
    public function __invoke(ListOpportunities $query): array
    {
        $this->viewers->requireNetworkAccess($query->viewerId);
        $f = $query->filters;

        $builder = $this->access->visibleTo($query->viewerId)->with('owner.profile');

        if (! empty($f['mine'])) {
            $builder->where('opportunities.member_id', $query->viewerId);
            if (($f['status'] ?? '') !== '') {
                $builder->where('opportunities.status', $f['status']);
            }
        } else {
            $builder->where('opportunities.status', OpportunityRules::STATUS_OPEN);
        }

        if (($f['type'] ?? '') !== '') {
            $builder->where('opportunities.type', $f['type']);
        }
        if (! empty($f['sector'])) {
            $builder->where(function (Builder $w) use ($f): void {
                foreach ((array) $f['sector'] as $slug) {
                    $w->orWhereJsonContains('opportunities.sectors', $slug);
                }
            });
        }
        if (($f['region'] ?? '') !== '') {
            $builder->where('opportunities.region', CaseInsensitiveLike::operator(), CaseInsensitiveLike::contains((string) $f['region']));
        }
        if (($f['q'] ?? '') !== '') {
            $like = CaseInsensitiveLike::contains((string) $f['q']);
            $op = CaseInsensitiveLike::operator();
            $builder->where(fn (Builder $w) => $w->where('opportunities.title', $op, $like)->orWhere('opportunities.description', $op, $like));
        }

        return CursorPaginator::paginate($builder, $query->cursor, $query->limit, descending: true);
    }
}
