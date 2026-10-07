<?php

declare(strict_types=1);

namespace Domain\Fees\Events;

use Shared\Events\BaseDomainEvent;

/** printing.request.paid.v1: request_id, member_id, fee_code, amount_minor, currency, intent_id. */
final class PrintRequestPaid extends BaseDomainEvent
{
    public function type(): string
    {
        return 'printing.request.paid.v1';
    }

    public function aggregateType(): string
    {
        return 'print_request';
    }
}
