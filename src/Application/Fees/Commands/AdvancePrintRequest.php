<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

/** Staff move a print request through the fulfilment queue. */
final readonly class AdvancePrintRequest
{
    public function __construct(
        public int $actorId,
        public int $requestId,
        public string $status,
        public ?string $note = null,
    ) {}
}
