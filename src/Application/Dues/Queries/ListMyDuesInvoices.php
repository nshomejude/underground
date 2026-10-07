<?php

declare(strict_types=1);

namespace Application\Dues\Queries;

/** The member's dues invoices, newest first, cursor-paginated. */
final readonly class ListMyDuesInvoices
{
    public function __construct(public int $userId, public ?string $cursor = null, public ?int $limit = null) {}
}
