<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Projects\Events\KpiReadingRecorded;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\ProjectKpi;
use Infrastructure\Projects\Models\ProjectKpiReading;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

/** Appends a reading (history is never overwritten); `current` follows the latest reading by date. */
final class RecordKpiReadingHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(RecordKpiReading $c): void
    {
        $this->access->assertAdmin($c->actorId);

        $kpi = ProjectKpi::query()->whereKey($c->kpiId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('KPI not found.');

        ProjectKpiReading::query()->create([
            'project_kpi_id' => $kpi->id,
            'value' => $c->value,
            'as_of' => $c->asOf,
            'recorded_by' => $c->actorId,
            'created_at' => now(),
        ]);

        $latest = ProjectKpiReading::query()->where('project_kpi_id', $kpi->id)->orderByDesc('as_of')->orderByDesc('id')->first();
        $kpi->forceFill(['current' => $latest->value, 'as_of' => $latest->as_of])->save();

        $payload = ['kpi_id' => $kpi->id, 'project_id' => (int) $kpi->project_id, 'value' => $c->value, 'as_of' => $c->asOf];
        $this->audit->record((int) $kpi->project_id, $c->actorId, 'kpi.reading', $payload,
            new KpiReadingRecorded((string) $kpi->id, (string) $c->actorId, $payload));
    }
}
