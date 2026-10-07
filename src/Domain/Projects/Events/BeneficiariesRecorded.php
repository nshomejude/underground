<?php

declare(strict_types=1);

namespace Domain\Projects\Events;

use Shared\Events\BaseDomainEvent;

/** projects.beneficiaries.recorded.v1: planned or actual beneficiary figures were recorded. */
final class BeneficiariesRecorded extends BaseDomainEvent
{
    public function type(): string
    {
        return 'projects.beneficiaries.recorded.v1';
    }

    public function aggregateType(): string
    {
        return 'project';
    }
}
