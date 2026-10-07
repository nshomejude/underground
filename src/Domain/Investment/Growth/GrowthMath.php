<?php

declare(strict_types=1);

namespace Domain\Investment\Growth;

/** Pure growth arithmetic on integer minor-unit figures. Percentages are rounded to 0.1. */
final class GrowthMath
{
    /** Year-over-year change in percent; null when the base is missing, zero or negative. */
    public static function yoy(?int $previous, ?int $current): ?float
    {
        if ($previous === null || $current === null || $previous <= 0) {
            return null;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }

    /** Compound annual growth rate in percent over $years; null when undefined. */
    public static function cagr(?int $first, ?int $last, int $years): ?float
    {
        if ($first === null || $last === null || $years < 1 || $first <= 0 || $last < 0) {
            return null;
        }

        return round((($last / $first) ** (1 / $years) - 1) * 100, 1);
    }

    /** @param list<int|float> $values */
    public static function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);

        return (float) ($n % 2 === 1 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2);
    }

    /**
     * Per-year value with YoY growth against the immediately preceding year (gaps give null).
     *
     * @param  array<int, int|null>  $byYear
     * @return array<int, array{value: int|null, yoy: float|null}>
     */
    public static function series(array $byYear): array
    {
        ksort($byYear);
        $out = [];

        foreach ($byYear as $year => $value) {
            $out[$year] = ['value' => $value, 'yoy' => self::yoy($byYear[$year - 1] ?? null, $value)];
        }

        return $out;
    }
}
