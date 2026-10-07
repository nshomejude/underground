<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\User;
use Application\Network\Opportunities\Support\MatchImpressionLog;
use Application\Network\Support\DirectoryReadModel;
use Application\Network\Support\MatchRanker;
use Application\Network\Support\ViewerStatus;

final class GetMatchesHandler
{
    public function __construct(
        private readonly DirectoryReadModel $directory,
        private readonly MatchRanker $matches,
        private readonly ViewerStatus $viewers,
        private readonly MatchImpressionLog $impressions,
    ) {}

    public function __invoke(GetMatches $query): MatchesPage
    {
        $standing = $this->viewers->requireNetworkAccess($query->viewerId);
        $viewer = User::query()->findOrFail($query->viewerId);

        $suggestions = $this->matches->suggestions($viewer, $query->limit);

        // Top of the matchmaking funnel: one batched insert for the whole page.
        $this->impressions->record(
            $viewer->id,
            'member',
            $suggestions->map(fn (array $c): array => ['id' => (int) $c['profile']->user_id, 'score' => $c['score']]),
            $query->surface,
        );

        return new MatchesPage(
            cards: $suggestions,
            tierNames: $this->directory->tierNames(),
            company: $this->directory->companyVerified($suggestions->map(fn (array $c) => (int) $c['profile']->user_id)->all()),
            viewer: $this->viewers->of($viewer, $standing),
        );
    }
}
