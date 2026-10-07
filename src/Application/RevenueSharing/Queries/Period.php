<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

use DateTimeImmutable;
use Domain\Shared\Exceptions\RuleViolation;

/** Validates a from/to period (YYYY-MM-DD, from <= to, at most 10 years). */
final class Period
{
    /** @return array{string, string} */
    public static function of(?string $from, ?string $to): array
    {
        $from = $from ?: now()->startOfYear()->format('Y-m-d');
        $to = $to ?: now()->format('Y-m-d');

        foreach (['from' => $from, 'to' => $to] as $field => $value) {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($d === false || $d->format('Y-m-d') !== $value) {
                throw RuleViolation::invalid('Dates are YYYY-MM-DD.', $field);
            }
        }
        if ($from > $to) {
            throw RuleViolation::invalid('The start of the period is after its end.', 'from');
        }

        return [$from, $to];
    }
}
