<?php

declare(strict_types=1);

namespace Application\Payments\Queries;

/** The reconciliation queue (finance staff only), newest first. */
final readonly class ListReconciliationExceptions
{
    public function __construct(
        public int $viewerId,
        public string $status = 'open',
        public ?string $cursor = null,
        public int $limit = 50,
    ) {}
}
