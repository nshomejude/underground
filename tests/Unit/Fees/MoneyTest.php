<?php

declare(strict_types=1);

namespace Tests\Unit\Fees;

use PHPUnit\Framework\TestCase;
use Shared\Money\Money;

final class MoneyTest extends TestCase
{
    public function test_xaf_is_shown_as_fcfa_with_a_space_thousands_separator(): void
    {
        $this->assertSame('10 000 FCFA', Money::format(10_000));
        $this->assertSame('25 000 FCFA', Money::format(25_000, 'XAF'));
        $this->assertSame('1 250 000 FCFA', Money::format(1_250_000));
        $this->assertSame('0 FCFA', Money::format(0));
        $this->assertSame('500 FCFA', Money::format(500));
    }

    public function test_other_currencies_keep_their_code(): void
    {
        $this->assertSame('1 200 USD', Money::format(1_200, 'usd'));
    }
}
