<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

/**
 * A member buys (upgrade) or renews (same plan) a paid plan online. Replaces staff
 * approval for plans sold online: the successful payment approves the plan request.
 * Handler returns the payment intent id.
 */
final readonly class StartPlanCheckout
{
    public function __construct(
        public int $userId,
        public int $planId,
        public string $msisdn,
        public ?string $channel,
        public string $idempotencyKey,
    ) {}
}
