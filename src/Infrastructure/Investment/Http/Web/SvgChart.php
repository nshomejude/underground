<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Http\Web;

use Illuminate\Support\HtmlString;

/** Server-rendered, dependency-free SVG charts (no CDN, no JS). Colours follow currentColor. */
final class SvgChart
{
    private const W = 640;

    private const H = 220;

    private const PAD = 40;

    /** @param array<string|int, int|float|null> $points label => value */
    public static function line(array $points, string $title): HtmlString
    {
        $values = array_filter($points, fn ($v) => $v !== null);
        if ($values === []) {
            return new HtmlString('<p class="chart-empty">No submitted figures yet.</p>');
        }

        [$min, $max] = [min(0, min($values)), max($values) ?: 1];
        $n = count($points);
        $step = $n > 1 ? (self::W - 2 * self::PAD) / ($n - 1) : 0;
        $y = fn (float $v): float => self::H - self::PAD - ($v - $min) / (($max - $min) ?: 1) * (self::H - 2 * self::PAD);

        $coords = [];
        $marks = '';
        $i = 0;
        foreach ($points as $label => $value) {
            $x = self::PAD + $i * $step + ($n === 1 ? (self::W - 2 * self::PAD) / 2 : 0);
            if ($value !== null) {
                $coords[] = round($x, 1).','.round($y((float) $value), 1);
                $marks .= sprintf('<circle cx="%.1f" cy="%.1f" r="4" fill="currentColor"><title>%s: %s</title></circle>', $x, $y((float) $value), e((string) $label), e(number_format((float) $value, 0, '.', ' ')));
            }
            $marks .= sprintf('<text x="%.1f" y="%d" font-size="11" text-anchor="middle" fill="currentColor" opacity=".7">%s</text>', $x, self::H - 12, e((string) $label));
            $i++;
        }

        return self::svg($title, sprintf('<polyline points="%s" fill="none" stroke="currentColor" stroke-width="2"/>', implode(' ', $coords)).$marks.self::axis($max));
    }

    /** @param array<string, int|float|null> $bars label => value (null = suppressed) */
    public static function bars(array $bars, string $title): HtmlString
    {
        if ($bars === []) {
            return new HtmlString('<p class="chart-empty">No data for this selection.</p>');
        }

        $max = max(1, ...array_map(fn ($v) => (float) ($v ?? 0), array_values($bars)));
        $slot = (self::W - 2 * self::PAD) / count($bars);
        $body = '';
        $i = 0;

        foreach ($bars as $label => $value) {
            $x = self::PAD + $i * $slot + $slot * 0.15;
            $w = $slot * 0.7;
            $text = $value === null ? 'suppressed' : number_format((float) $value, 0, '.', ' ');
            $h = $value === null ? 0 : max(0, (float) $value) / $max * (self::H - 2 * self::PAD);
            $body .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="currentColor" opacity=".8"><title>%s: %s</title></rect>', $x, self::H - self::PAD - $h, $w, $h, e((string) $label), e($text));
            $body .= sprintf('<text x="%.1f" y="%d" font-size="10" text-anchor="middle" fill="currentColor" opacity=".7">%s</text>', $x + $w / 2, self::H - 12, e(mb_strimwidth((string) $label, 0, 14, '…')));
            $i++;
        }

        return self::svg($title, $body.self::axis($max));
    }

    private static function axis(float $max): string
    {
        return sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="currentColor" opacity=".3"/><text x="4" y="%d" font-size="10" fill="currentColor" opacity=".6">%s</text>',
            self::PAD, self::H - self::PAD, self::W - self::PAD, self::H - self::PAD, self::PAD - 4, e(number_format($max, 0, '.', ' ')));
    }

    private static function svg(string $title, string $body): HtmlString
    {
        return new HtmlString(sprintf('<svg viewBox="0 0 %d %d" role="img" aria-label="%s" style="width:100%%;height:auto;max-width:%dpx"><title>%s</title>%s</svg>',
            self::W, self::H, e($title), self::W, e($title), $body));
    }
}
