<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

use Application\Network\Opportunities\Support\FunnelReader;
use Carbon\CarbonImmutable;
use Domain\Network\Matching\MatchScorer;
use Domain\Network\Opportunities\OpportunityMatcher;
use Domain\Shared\Exceptions\RuleViolation;

final class MatchmakingAnalyticsHandler
{
    public const MAX_DAYS = 731;

    public function __construct(
        private readonly FunnelReader $reader,
        private readonly MatchScorer $memberScorer,
        private readonly OpportunityMatcher $opportunityMatcher,
    ) {}

    /** @return array<string, mixed> */
    public function __invoke(MatchmakingAnalytics $query): array
    {
        [$from, $to] = self::range($query->from, $query->to);

        $funnel = $this->reader->funnel($from, $to, $query->sector, $query->region);

        return [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'filters' => ['sector' => $query->sector, 'region' => $query->region],
            'funnel' => $funnel,
            'conversion' => [
                'request_rate' => self::rate($funnel['requests'], $funnel['impressions']),
                'acceptance_rate' => self::rate($funnel['accepted'], $funnel['requests']),
                'response_rate' => self::rate($funnel['responses'], $funnel['opportunities']),
                'win_rate' => self::rate($funnel['won'], $funnel['won'] + $funnel['lost']),
            ],
            'response_times' => [
                'connections' => $this->reader->connectionResponseTimes($from, $to),
                'opportunities' => $this->reader->opportunityResponseTimes($from, $to),
            ],
            'quality' => $this->reader->quality($from, $to),
            'breakdown' => $this->reader->breakdown($from, $to),
            'weights' => [
                'member' => $this->memberScorer->weights(),
                'opportunity' => $this->opportunityMatcher->weights(),
            ],
        ];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function range(string $from, string $to): array
    {
        try {
            $f = CarbonImmutable::createFromFormat('!Y-m-d', $from);
            $t = CarbonImmutable::createFromFormat('!Y-m-d', $to);
        } catch (\Throwable) {
            $f = $t = false;
        }
        if (! $f instanceof CarbonImmutable || ! $t instanceof CarbonImmutable) {
            throw RuleViolation::invalid('Dates must be YYYY-MM-DD.', 'from');
        }
        if ($f->greaterThan($t)) {
            throw RuleViolation::invalid('The start date is after the end date.', 'from');
        }
        if ($f->diffInDays($t) > self::MAX_DAYS) {
            throw RuleViolation::invalid('Choose a range of at most two years.', 'from');
        }

        return [$f, $t];
    }

    public static function rate(int $part, int $whole): ?float
    {
        return $whole > 0 ? round($part / $whole, 4) : null;
    }
}
