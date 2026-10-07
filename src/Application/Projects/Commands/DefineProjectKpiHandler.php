<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\ProjectKpi;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class DefineProjectKpiHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(DefineProjectKpi $c): int
    {
        $this->access->assertAdmin($c->actorId);
        if (trim($c->name) === '') {
            throw RuleViolation::invalid('Name the KPI.', 'name');
        }
        if ($c->target == $c->baseline) {
            throw RuleViolation::invalid('The target must differ from the baseline.', 'target');
        }

        $project = $this->access->managed($c->projectId);
        $kpi = ProjectKpi::query()->create([
            'project_id' => $project->id,
            'name' => trim($c->name),
            'unit' => trim($c->unit),
            'baseline' => $c->baseline,
            'target' => $c->target,
            'current' => $c->baseline,
        ]);

        $this->audit->record($project->id, $c->actorId, 'kpi.defined', ['kpi_id' => $kpi->id, 'name' => $kpi->name, 'target' => $c->target]);

        return (int) $kpi->id;
    }
}
