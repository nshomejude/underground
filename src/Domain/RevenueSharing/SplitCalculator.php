<?php

declare(strict_types=1);

namespace Domain\RevenueSharing;

use InvalidArgumentException;

/**
 * Pure revenue-split arithmetic on integer XAF (no minor unit), percentages in
 * basis points (7200 = 72%).
 *
 *   share(beneficiary) = round_half_up(amount x pct / 100)   for every non-residual beneficiary
 *   share(residual)    = amount - sum(other shares)           (FECAPME)
 *
 * so the shares always add up to the amount exactly.
 */
final class SplitCalculator
{
    public const FULL = 10000;

    /** round_half_up(amount x bp / 10000), half away from zero, exact integer arithmetic. */
    public static function roundHalfUp(int $amount, int $bp): int
    {
        if ($amount < 0) {
            return -self::roundHalfUp(-$amount, $bp);
        }

        return intdiv($amount * $bp + intdiv(self::FULL, 2), self::FULL);
    }

    /**
     * @param  array<string, int>  $bps  non-residual beneficiary => basis points
     * @return array<string, int> beneficiary => share (non-residual first, residual last)
     */
    public static function split(int $amount, array $bps, string $residual): array
    {
        self::guard($bps, $residual);

        $shares = [];
        foreach ($bps as $code => $bp) {
            $shares[$code] = self::roundHalfUp($amount, $bp);
        }
        $shares[$residual] = $amount - array_sum($shares);

        return $shares;
    }

    /**
     * Shares to reverse for a refund of $refund on a payment of $paymentAmount, given
     * what earlier refunds already reversed. Cumulative rounding: after this refund the
     * total reversed per beneficiary is round_half_up(total refunded x pct), and a full
     * refund reverses exactly the original allocation. Residual to $residual.
     *
     * @param  array<string, int>  $bps
     * @param  array<string, int>  $reversedSoFar  beneficiary => amount already reversed (positive)
     * @return array<string, int> beneficiary => amount to reverse now (positive)
     */
    public static function reversal(int $paymentAmount, array $bps, array $reversedSoFar, int $refundedSoFar, int $refund, string $residual): array
    {
        self::guard($bps, $residual);
        if ($refund <= 0 || $refundedSoFar < 0 || $refundedSoFar + $refund > $paymentAmount) {
            throw new InvalidArgumentException('The refund must be positive and not exceed what remains of the payment.');
        }

        $cumulative = $refundedSoFar + $refund;
        $original = self::split($paymentAmount, $bps, $residual);
        $shares = [];

        foreach ($bps as $code => $bp) {
            $target = $cumulative === $paymentAmount ? $original[$code] : self::roundHalfUp($cumulative, $bp);
            $shares[$code] = max(0, min($target - ($reversedSoFar[$code] ?? 0), $refund - array_sum($shares)));
        }
        $shares[$residual] = $refund - array_sum($shares);

        return $shares;
    }

    /** '72' => 7200, '72.5' => 7250 (at most two decimals, 0..100). */
    public static function percentToBp(string|int|float $percent): int
    {
        $s = trim((string) $percent);
        if (! preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $s, $m)) {
            throw new InvalidArgumentException('A percentage has at most two decimals.');
        }
        $bp = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
        if ($bp > self::FULL) {
            throw new InvalidArgumentException('A percentage cannot exceed 100.');
        }

        return $bp;
    }

    public static function bpToPercent(int $bp): string
    {
        $whole = intdiv($bp, 100);
        $frac = $bp % 100;

        return $frac === 0 ? (string) $whole : rtrim(sprintf('%d.%02d', $whole, $frac), '0');
    }

    /** @param array<string, int> $bps */
    private static function guard(array $bps, string $residual): void
    {
        if (array_key_exists($residual, $bps)) {
            throw new InvalidArgumentException('The residual beneficiary takes the remainder; it has no percentage of its own.');
        }
        foreach ($bps as $bp) {
            if ($bp < 0) {
                throw new InvalidArgumentException('A percentage cannot be negative.');
            }
        }
        if (array_sum($bps) > self::FULL) {
            throw new InvalidArgumentException('The percentages add up to more than 100.');
        }
    }
}
