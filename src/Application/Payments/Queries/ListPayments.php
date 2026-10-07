<?php

declare(strict_types=1);

namespace Application\Payments\Queries;

/**
 * Newest-first, cursor-paginated payments. With $payerId set: that member's own payments
 * (any viewer may ask for their own). Without: every payment, finance staff only.
 */
final readonly class ListPayments
{
    public function __construct(
        public int $viewerId,
        public ?int $payerId,
        public ?string $status = null,
        public ?string $purpose = null,
        public ?string $cursor = null,
        public int $limit = 25,
    ) {}
}
