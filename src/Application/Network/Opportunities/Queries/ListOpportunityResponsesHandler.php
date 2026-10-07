<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

use Application\Network\Opportunities\Support\OpportunityAccess;
use Application\Network\Opportunities\Support\PairRelations;
use Application\Network\Support\ViewerStatus;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityResponseRecord;
use Shared\Api\CursorPaginator;

final class ListOpportunityResponsesHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly OpportunityAccess $access,
        private readonly PairRelations $pairs,
    ) {}

    /** @return array{data: list<OpportunityResponseRecord>, meta: array<string, mixed>} */
    public function __invoke(ListOpportunityResponses $query): array
    {
        $this->viewers->requireNetworkAccess($query->viewerId);
        $opportunity = $this->access->owned($query->viewerId, $query->opportunityId);

        $builder = OpportunityResponseRecord::query()
            ->with('responder.profile')
            ->where('opportunity_id', $opportunity->id);
        $this->pairs->excludeBlocked($builder, 'opportunity_responses.responder_id', $query->viewerId);

        return CursorPaginator::paginate($builder, $query->cursor, $query->limit, descending: true);
    }
}
