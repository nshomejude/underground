<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

/** Start a contribution: dispatches the frozen InitiatePayment and returns the payment intent id. */
final readonly class ContributeToProject
{
    public function __construct(
        public int $projectId,
        public ?int $payerUserId,
        public int $amountMinor,
        public string $msisdn,
        public ?string $channel,
        public ?string $displayName,
        public bool $anonymous,
        public string $idempotencyKey,
    ) {}
}
