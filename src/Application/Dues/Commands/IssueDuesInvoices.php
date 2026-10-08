<?php

declare(strict_types=1);

namespace Application\Dues\Commands;

/**
 * Issue the year's dues invoice to every approved member whose tier has a schedule
 * for that year. Members already invoiced for the year are skipped, so re-running
 * is safe. Handler returns the number of invoices issued. With a userId only that
 * member is considered (the admin member page's "Renew membership" action).
 */
final readonly class IssueDuesInvoices
{
    public function __construct(public int $year, public ?string $tierSlug = null, public ?int $userId = null) {}
}
