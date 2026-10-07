<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

use App\Models\MemberProfile;
use Application\Network\Opportunities\Support\OpportunityAccess;
use Application\Network\Opportunities\Support\OpportunityMatching;
use Application\Network\Support\ViewerStatus;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityRecord;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityResponseRecord;

final class GetOpportunityHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly OpportunityAccess $access,
        private readonly OpportunityMatching $matching,
    ) {}

    /**
     * @return array{opportunity: OpportunityRecord, is_owner: bool, my_response: ?OpportunityResponseRecord,
     *               match: ?array{score: int, reasons: list<string>}, response_counts: ?array<string, int>}
     */
    public function __invoke(GetOpportunity $query): array
    {
        $this->viewers->requireNetworkAccess($query->viewerId);
        $record = $this->access->viewable($query->viewerId, $query->opportunityId);
        $record->loadMissing('owner.profile');
        $isOwner = (int) $record->member_id === $query->viewerId;

        return [
            'opportunity' => $record,
            'is_owner' => $isOwner,
            'my_response' => $isOwner ? null : OpportunityResponseRecord::query()
                ->where('opportunity_id', $record->id)->where('responder_id', $query->viewerId)->first(),
            'match' => $isOwner ? null : $this->matching->score($record, MemberProfile::query()->where('user_id', $query->viewerId)->first()),
            'response_counts' => $isOwner ? OpportunityResponseRecord::query()->where('opportunity_id', $record->id)
                ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')
                ->map(fn ($n): int => (int) $n)->all() : null,
        ];
    }
}
