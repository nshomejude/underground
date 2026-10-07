<?php

declare(strict_types=1);

namespace Domain\Projects\Events;

use Shared\Events\BaseDomainEvent;

/** projects.kpi.reading_recorded.v1: a KPI reading was recorded (history is preserved). */
final class KpiReadingRecorded extends BaseDomainEvent
{
    public function type(): string
    {
        return 'projects.kpi.reading_recorded.v1';
    }

    public function aggregateType(): string
    {
        return 'project_kpi';
    }
}
