<?php

declare(strict_types=1);

namespace Domain\Fees\Events;

use Shared\Events\BaseDomainEvent;

/** printing.request.created.v1: request_id, member_id, document, fee_code, amount_minor, currency. */
final class PrintRequestCreated extends BaseDomainEvent
{
    public function type(): string
    {
        return 'printing.request.created.v1';
    }

    public function aggregateType(): string
    {
        return 'print_request';
    }
}
