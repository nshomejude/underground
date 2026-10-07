<?php

declare(strict_types=1);

namespace Domain\Projects;

/** Progress of a KPI from its baseline towards its target, as a 0..100 percent. */
final class KpiProgress
{
    public static function percent(float $baseline, float $target, float $current): int
    {
        $span = $target - $baseline;
        if ($span == 0.0) {
            return $current >= $target ? 100 : 0;
        }

        return (int) max(0, min(100, floor((($current - $baseline) / $span) * 100)));
    }
}
