<?php

declare(strict_types=1);

namespace Application\Fees\Queries;

/** Staff fulfilment queue with filters. */
final readonly class ListPrintRequests
{
    public function __construct(
        public int $actorId,
        public ?string $status = null,
        public ?string $document = null,
        public ?string $deliveryMethod = null,
        public ?string $cursor = null,
        public int $limit = 50,
    ) {}
}
