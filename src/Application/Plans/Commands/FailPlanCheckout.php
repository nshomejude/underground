<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

/** A plan checkout payment failed: the pending subscription is marked failed (the member may retry). */
final readonly class FailPlanCheckout
{
    public function __construct(public int $subscriptionId, public string $intentId) {}
}
