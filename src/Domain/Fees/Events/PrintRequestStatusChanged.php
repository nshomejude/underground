<?php

declare(strict_types=1);

namespace Domain\Fees\Events;

use Shared\Events\BaseDomainEvent;

/** printing.request.status_changed.v1: request_id, member_id, from, to, note. */
final class PrintRequestStatusChanged extends BaseDomainEvent
{
    public function type(): string
    {
        return 'printing.request.status_changed.v1';
    }

    public function aggregateType(): string
    {
        return 'print_request';
    }
}
