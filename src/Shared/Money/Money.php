<?php

declare(strict_types=1);

namespace Shared\Money;

/**
 * The one place prices are formatted for people. Amounts are integer minor units; XAF has
 * no minor unit, so 10000 XAF is shown as "10 000 FCFA" (space thousands separator).
 */
final class Money
{
    public const DEFAULT_CURRENCY = 'XAF';

    public static function format(int $amountMinor, string $currency = self::DEFAULT_CURRENCY): string
    {
        $currency = strtoupper($currency);
        $label = $currency === 'XAF' ? 'FCFA' : $currency;

        return number_format($amountMinor, 0, '.', ' ').' '.$label;
    }
}
