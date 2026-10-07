<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

use App\Models\MemberProfile;
use Application\Network\Opportunities\Support\MatchImpressionLog;
use Application\Network\Opportunities\Support\OpportunityMatching;
use Application\Network\Support\ViewerStatus;
use Domain\Network\Opportunities\ScoreBand;
use Illuminate\Support\Collection;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityRecord;

final class GetMatchedOpportunitiesHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly OpportunityMatching $matching,
        private readonly MatchImpressionLog $impressions,
        private readonly ScoreBand $bands,
    ) {}

    /** @return Collection<int, array{opportunity: OpportunityRecord, score: int, band: string, reasons: list<string>}> */
    public function __invoke(GetMatchedOpportunities $query): Collection
    {
        $this->viewers->requireNetworkAccess($query->viewerId);
        $mine = MemberProfile::query()->where('user_id', $query->viewerId)->first();

        $matches = $this->matching->opportunitiesFor($query->viewerId, $mine, max(1, min(50, $query->limit)))
            ->map(fn (array $m): array => $m + ['band' => $this->bands->of($m['score'])]);
        $matches->each(fn (array $m) => $m['opportunity']->loadMissing('owner.profile'));

        $this->impressions->record(
            $query->viewerId,
            'opportunity',
            $matches->map(fn (array $m): array => ['id' => (int) $m['opportunity']->id, 'score' => $m['score']]),
            $query->surface,
        );

        return $matches;
    }
}
