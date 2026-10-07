<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Eloquent\Dues;

use DateTimeImmutable;
use Domain\Dues\Repositories\DuesInvoiceRepository;
use Domain\Shared\Contracts\CompanyStanding;
use Shared\Contracts\DefaultCompanyStanding;

/**
 * Good standing = an approved member (the default rule) AND no dues invoice still
 * open after its grace period. Overdue but within grace still counts as good standing.
 */
final class DuesAwareCompanyStanding implements CompanyStanding
{
    public function __construct(
        private readonly DefaultCompanyStanding $approved,
        private readonly DuesInvoiceRepository $invoices,
    ) {}

    public function isInGoodStanding(int $userId): bool
    {
        return $this->approved->isInGoodStanding($userId)
            && $this->invoices->countBeyondGrace($userId, new DateTimeImmutable(now()->format('Y-m-d'))) === 0;
    }
}
