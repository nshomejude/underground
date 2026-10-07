<?php

declare(strict_types=1);

namespace Domain\Governance\Services;

use Domain\Governance\ValueObjects\MotionSnapshot;

/** Counts, percentages and the outcome of a motion. Pure arithmetic over ballots. */
final class TallyCalculator
{
    /**
     * @param  list<array{choice: string, weight: int, voters?: int}>  $ballots  one entry per member, or one
     *                                                                           aggregated entry per choice carrying `voters` (never member ids)
     * @return array<string, mixed>
     */
    public function tally(MotionSnapshot $motion, array $ballots): array
    {
        $counts = array_fill_keys($motion->choices, 0);
        $voters = 0;

        foreach ($ballots as $ballot) {
            if (array_key_exists($ballot['choice'], $counts)) {
                $counts[$ballot['choice']] += (int) $ballot['weight'];
            }
            $voters += (int) ($ballot['voters'] ?? 1);
        }

        $total = array_sum($counts);
        $percentages = [];
        foreach ($counts as $choice => $count) {
            $percentages[$choice] = $total > 0 ? round($count / $total * 100, 1) : 0.0;
        }

        $quorum = $motion->quorum;
        $threshold = $motion->passThreshold;
        $winners = [];
        $forShare = null;
        $quorumMet = $voters >= $quorum;

        if (! $quorumMet) {
            $outcome = 'no_quorum';
        } elseif ($motion->isDecision()) {
            $for = $counts['For'] ?? 0;
            $against = $counts['Against'] ?? 0;
            $decisive = $for + $against;
            $forShare = $decisive > 0 ? round($for / $decisive * 100, 1) : null;
            // Inclusive threshold, compared without float division so exact edges hold.
            $outcome = $decisive > 0 && round($for * 100, 6) >= round($threshold * $decisive, 6) ? 'passed' : 'rejected';
        } else {
            $max = $counts === [] ? 0 : max($counts);
            $winners = $max > 0 ? array_keys(array_filter($counts, fn (int $c): bool => $c === $max)) : [];
            $outcome = count($winners) === 1 ? 'decided' : 'tied';
        }

        return [
            'counts' => $counts,
            'percentages' => $percentages,
            'voters' => $voters,
            'weighted_total' => $total,
            'weighted' => $motion->weighted,
            'quorum' => $quorum,
            'quorum_met' => $quorumMet,
            'threshold' => $threshold,
            'for_share' => $forShare,
            'winners' => $winners,
            'outcome' => $outcome,
        ];
    }
}
