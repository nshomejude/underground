<?php

declare(strict_types=1);

namespace Application\Analytics;

/**
 * Cell suppression for public figures: any bucket with fewer than k members is hidden and
 * folded into "Other". If "Other" itself is non-zero but under k, its count is withheld too
 * (shown as null), so a single small bucket can never be read off.
 */
final class KAnonymity
{
    public const OTHER = 'Other (suppressed)';

    public function threshold(): int
    {
        return max(1, (int) config('analytics.k_anonymity', 5));
    }

    /**
     * @param  array<string, int>  $buckets
     * @return list<array{label: string, count: ?int}>
     */
    public function suppress(array $buckets): array
    {
        $k = $this->threshold();
        $shown = [];
        $other = 0;

        foreach ($buckets as $label => $count) {
            if ($count >= $k) {
                $shown[] = ['label' => (string) $label, 'count' => (int) $count];
            } else {
                $other += (int) $count;
            }
        }

        usort($shown, static fn (array $a, array $b): int => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);

        if ($other > 0) {
            $shown[] = ['label' => self::OTHER, 'count' => $other >= $k ? $other : null];
        }

        return $shown;
    }
}
