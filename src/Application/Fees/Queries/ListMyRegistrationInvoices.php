<?php

declare(strict_types=1);

namespace Application\Fees\Queries;

/** The member's registration invoices. */
final readonly class ListMyRegistrationInvoices
{
    public function __construct(
        public int $userId,
    ) {}
}
