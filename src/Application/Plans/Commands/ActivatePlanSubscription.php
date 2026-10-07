<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

/**
 * A plan checkout payment succeeded (from payments.payment.succeeded.v1): start the
 * paid period and, for an upgrade, approve the plan request and move the member.
 * Handler returns true when the subscription was activated by this call.
 */
final readonly class ActivatePlanSubscription
{
    public function __construct(
        public int $subscriptionId,
        public string $intentId,
        public int $amountMinor,
        public string $currency,
    ) {}
}
