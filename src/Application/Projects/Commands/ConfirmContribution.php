<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Reaction to payments.payment.succeeded.v1 (purpose project_contribution). Idempotent per intent. */
final readonly class ConfirmContribution
{
    public function __construct(
        public string $intentId,
        public int $projectId,
        public ?int $memberId,
        public int $amountMinor,
        public string $currency,
        public string $confirmedAt,
    ) {}
}
