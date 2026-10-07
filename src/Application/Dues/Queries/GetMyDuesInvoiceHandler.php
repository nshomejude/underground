<?php

declare(strict_types=1);

namespace Application\Dues\Queries;

use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;

final class GetMyDuesInvoiceHandler
{
    public function __invoke(GetMyDuesInvoice $query): DuesInvoiceRecord
    {
        return DuesInvoiceRecord::query()->where('user_id', $query->userId)->find($query->invoiceId)
            ?? throw RuleViolation::notFound('Invoice not found.');
    }
}
