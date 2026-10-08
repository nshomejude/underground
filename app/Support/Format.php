<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Shared\Money\Money;

/**
 * Locale-aware display formatting (fr-CM default).
 *   Format::date($d)      → "06 oct. 2026" (fr) / "06 Oct 2026" (en)
 *   Format::dateTime($d)  → "06 oct. 2026, 14:05"
 *   Format::number(2547)  → "2 547" (space in fr, comma in en)
 *   Format::money(10000)  → "10 000 FCFA" (delegates to Shared\Money\Money::format)
 * Blade: @date($d), @number($n), @money($minor).
 */
final class Format
{
    public static function date(DateTimeInterface|string|null $value, ?string $locale = null): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $locale ??= app()->getLocale();
        $date = Carbon::parse($value)->locale($locale);

        return $locale === 'fr' ? $date->translatedFormat('d M Y') : $date->format('d M Y');
    }

    public static function dateTime(DateTimeInterface|string|null $value, ?string $locale = null): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return self::date($value, $locale).', '.Carbon::parse($value)->format('H:i');
    }

    public static function number(int|float|string|null $value, int $decimals = 0, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $value = (float) ($value ?? 0);

        return $locale === 'fr'
            ? number_format($value, $decimals, ',', ' ')
            : number_format($value, $decimals, '.', ',');
    }

    public static function money(int $amountMinor, string $currency = 'XAF'): string
    {
        return Money::format($amountMinor, $currency);
    }
}
