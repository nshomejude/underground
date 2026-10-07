<?php

declare(strict_types=1);

namespace Domain\Plans\Subscriptions;

use DateTimeImmutable;
use Domain\Shared\Exceptions\RuleViolation;

/**
 * The period a paid plan buys. A renewal paid while the current period still runs
 * starts the day after it ends, so early payers lose nothing.
 */
final readonly class SubscriptionPeriod
{
    private function __construct(public DateTimeImmutable $start, public DateTimeImmutable $end) {}

    public static function for(string $billingInterval, DateTimeImmutable $today, ?DateTimeImmutable $currentEnd = null): self
    {
        $length = match ($billingInterval) {
            'year' => '+1 year',
            'month' => '+1 month',
            default => throw RuleViolation::invalid('This plan is not sold as a subscription.', 'plan_id'),
        };

        $today = $today->setTime(0, 0);
        $start = $currentEnd !== null && $currentEnd->setTime(0, 0) >= $today
            ? $currentEnd->setTime(0, 0)->modify('+1 day')
            : $today;

        return new self($start, $start->modify($length)->modify('-1 day'));
    }
}
