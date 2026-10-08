<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Support;

use Domain\Network\Opportunities\ScoreBand;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Records which matches a member was shown: the top of the matchmaking funnel.
 * One batched INSERT per page of suggestions; a logging failure never breaks
 * the page that showed the matches.
 */
final class MatchImpressionLog
{
    public const SURFACES = ['matches_page', 'api', 'opportunity_matches', 'opportunity_feed'];

    public function __construct(private readonly ScoreBand $bands) {}

    /** @param  iterable<int, array{id: int, score: ?int}>  $shown */
    public function record(int $viewerId, string $subjectType, iterable $shown, string $surface): void
    {
        if (! (bool) config('matchmaking.log_impressions', true)) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($shown as $item) {
            $score = (int) ($item['score'] ?? 0);
            $rows[] = [
                'viewer_id' => $viewerId,
                'subject_type' => $subjectType,
                'subject_id' => (int) $item['id'],
                'score' => max(0, min(100, $score)),
                'score_band' => $this->bands->of($score),
                'surface' => $surface,
                'shown_at' => $now->format('Y-m-d H:i:s'),
            ];
        }

        if ($rows === []) {
            return;
        }

        // Queued: the multi-row INSERT no longer runs inside the page render.
        try {
            InsertMatchImpressions::dispatch($rows);
        } catch (Throwable $e) {
            Log::warning('Could not log match impressions.', ['error' => $e->getMessage()]);
        }
    }
}
