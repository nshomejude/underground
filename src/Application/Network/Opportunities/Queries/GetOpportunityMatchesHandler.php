<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

use App\Models\MemberProfile;
use Application\Network\Opportunities\Support\MatchImpressionLog;
use Application\Network\Opportunities\Support\OpportunityAccess;
use Application\Network\Opportunities\Support\OpportunityMatching;
use Application\Network\Support\ViewerStatus;
use Domain\Network\Opportunities\ScoreBand;
use Illuminate\Support\Collection;

final class GetOpportunityMatchesHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly OpportunityAccess $access,
        private readonly OpportunityMatching $matching,
        private readonly MatchImpressionLog $impressions,
        private readonly ScoreBand $bands,
    ) {}

    /** @return Collection<int, array{profile: MemberProfile, score: int, band: string, reasons: list<string>}> */
    public function __invoke(GetOpportunityMatches $query): Collection
    {
        $this->viewers->requireNetworkAccess($query->viewerId);
        $opportunity = $this->access->owned($query->viewerId, $query->opportunityId);

        $matches = $this->matching->companiesFor($opportunity, max(1, min(50, $query->limit)))
            ->map(fn (array $m): array => $m + ['band' => $this->bands->of($m['score'])]);

        $this->impressions->record(
            $query->viewerId,
            'member',
            $matches->map(fn (array $m): array => ['id' => (int) $m['profile']->user_id, 'score' => $m['score']]),
            $query->surface,
        );

        return $matches;
    }
}
