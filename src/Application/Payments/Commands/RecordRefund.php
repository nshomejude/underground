<?php

declare(strict_types=1);

namespace Application\Payments\Commands;

/** Finance staff record that a succeeded payment was refunded to the payer (done at the provider or bank). */
final readonly class RecordRefund
{
    public function __construct(
        public string $intentId,
        public int $actorId,
        public int $amountMinor,
        public string $reason,
    ) {}
}
