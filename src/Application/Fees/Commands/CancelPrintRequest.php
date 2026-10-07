<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

/** A member cancels an unpaid print request. */
final readonly class CancelPrintRequest
{
    public function __construct(
        public int $userId,
        public int $requestId,
    ) {}
}
