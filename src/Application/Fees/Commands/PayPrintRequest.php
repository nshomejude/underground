<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

/** Retry paying a print request still waiting for payment. Returns the intent id. */
final readonly class PayPrintRequest
{
    public function __construct(
        public int $userId,
        public int $requestId,
        public string $msisdn,
        public ?string $channel,
        public string $idempotencyKey,
    ) {}
}
