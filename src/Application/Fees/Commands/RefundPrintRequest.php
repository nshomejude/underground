<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

/** Finance staff cancel a paid print request and record the refund with the Payments context. */
final readonly class RefundPrintRequest
{
    public function __construct(
        public int $actorId,
        public int $requestId,
        public string $reason,
    ) {}
}
