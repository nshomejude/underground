<?php

declare(strict_types=1);

namespace Domain\Payments;

use Domain\Shared\Exceptions\RuleViolation;

/** A Cameroonian mobile number as E.164 digits without "+" (2376XXXXXXXX). Never persisted in clear. */
final readonly class Msisdn
{
    private function __construct(public string $digits) {}

    public static function parse(string $input): self
    {
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 9) {
            $digits = '237'.$digits;
        }
        if (preg_match('/^2376\d{8}$/', $digits) !== 1) {
            throw RuleViolation::invalid('Enter a valid Cameroonian mobile number (6XX XXX XXX).', 'msisdn');
        }

        return new self($digits);
    }

    /** The 9-digit national number (6XXXXXXXX). */
    public function national(): string
    {
        return substr($this->digits, 3);
    }

    public function masked(): string
    {
        return '+237 6** *** '.substr($this->digits, -3);
    }
}
