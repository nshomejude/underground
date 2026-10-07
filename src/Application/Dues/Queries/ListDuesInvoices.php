<?php

declare(strict_types=1);

namespace Application\Dues\Queries;

/** Staff view of invoices. Status may be issued, overdue, paid, waived or null for all. */
final readonly class ListDuesInvoices
{
    public function __construct(public ?int $year = null, public ?string $status = null, public int $perPage = 50) {}
}
