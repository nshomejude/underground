<?php

declare(strict_types=1);

namespace Application\Dues\Queries;

/** One of the member's invoices; another member's invoice is reported as not found. */
final readonly class GetMyDuesInvoice
{
    public function __construct(public int $userId, public int $invoiceId) {}
}
