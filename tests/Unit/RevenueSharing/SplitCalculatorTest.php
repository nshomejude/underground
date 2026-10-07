<?php

declare(strict_types=1);

namespace Tests\Unit\RevenueSharing;

use Domain\RevenueSharing\SplitCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SplitCalculatorTest extends TestCase
{
    /** @return iterable<string, array{int, int, int}> amount, opesware bp, expected opesware share */
    public static function amounts(): iterable
    {
        yield '1 XAF at 72%' => [1, 7200, 1];        // 0.72 -> 1
        yield '3 XAF at 72%' => [3, 7200, 2];        // 2.16 -> 2
        yield '9999 XAF at 72%' => [9999, 7200, 7199]; // 7199.28 -> 7199
        yield '10001 XAF at 72%' => [10001, 7200, 7201]; // 7200.72 -> 7201
        yield '25 XAF at 72%' => [25, 7200, 18];      // 18.00
        yield 'half rounds up' => [25, 7000, 18];     // 17.5 -> 18
        yield '0 XAF' => [0, 7200, 0];
        yield 'printing 100%' => [3333, 10000, 3333];
        yield 'donation 0%' => [3333, 0, 0];
    }

    #[DataProvider('amounts')]
    public function test_shares_round_half_up_and_always_sum_to_the_amount(int $amount, int $bp, int $expected): void
    {
        $shares = SplitCalculator::split($amount, ['opesware' => $bp], 'fecapme');

        $this->assertSame($expected, $shares['opesware']);
        $this->assertSame($amount - $expected, $shares['fecapme']);
        $this->assertSame($amount, array_sum($shares));
    }

    public function test_half_up_is_symmetric_for_negative_amounts(): void
    {
        $this->assertSame(-18, SplitCalculator::roundHalfUp(-25, 7000));
        $this->assertSame(18, SplitCalculator::roundHalfUp(25, 7000));
    }

    public function test_several_beneficiaries_with_residual_to_fecapme(): void
    {
        $shares = SplitCalculator::split(10001, ['opesware' => 7200, 'partner' => 1050], 'fecapme');

        $this->assertSame(['opesware' => 7201, 'partner' => 1050, 'fecapme' => 1750], $shares);
    }

    public function test_rejects_percentages_above_100(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SplitCalculator::split(100, ['opesware' => 7200, 'partner' => 3000], 'fecapme');
    }

    public function test_a_full_refund_reverses_exactly_the_original_allocation(): void
    {
        foreach ([1, 3, 9999, 10001] as $amount) {
            $original = SplitCalculator::split($amount, ['opesware' => 7200], 'fecapme');
            $reversal = SplitCalculator::reversal($amount, ['opesware' => 7200], [], 0, $amount, 'fecapme');

            $this->assertSame($original, $reversal, "amount {$amount}");
        }
    }

    public function test_partial_refunds_are_proportional_and_cumulative_rounding_never_overshoots(): void
    {
        $amount = 3; // original: opesware 2, fecapme 1
        $reversed = [];
        $refunded = 0;
        $totals = ['opesware' => 0, 'fecapme' => 0];

        foreach ([1, 1, 1] as $refund) {
            $r = SplitCalculator::reversal($amount, ['opesware' => 7200], $reversed, $refunded, $refund, 'fecapme');
            $this->assertSame($refund, array_sum($r));
            foreach ($r as $code => $value) {
                $reversed[$code] = ($reversed[$code] ?? 0) + $value;
                $totals[$code] += $value;
            }
            $refunded += $refund;
        }

        $this->assertSame(['opesware' => 2, 'fecapme' => 1], $totals);
    }

    public function test_a_partial_refund_of_half(): void
    {
        $r = SplitCalculator::reversal(10001, ['opesware' => 7200], [], 0, 5000, 'fecapme');

        $this->assertSame(['opesware' => 3600, 'fecapme' => 1400], $r);
    }

    public function test_percent_strings_convert_to_basis_points(): void
    {
        $this->assertSame(7200, SplitCalculator::percentToBp('72'));
        $this->assertSame(7250, SplitCalculator::percentToBp('72.5'));
        $this->assertSame(1, SplitCalculator::percentToBp('0.01'));
        $this->assertSame('72.5', SplitCalculator::bpToPercent(7250));
        $this->assertSame('72', SplitCalculator::bpToPercent(7200));
    }

    public function test_rejects_bad_percent_strings(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SplitCalculator::percentToBp('72.555');
    }
}
