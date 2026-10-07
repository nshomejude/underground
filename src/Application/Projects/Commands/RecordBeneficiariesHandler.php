<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Projects\Catalog;
use Domain\Projects\Events\BeneficiariesRecorded;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\ProjectBeneficiaryReport;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class RecordBeneficiariesHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(RecordBeneficiaries $c): void
    {
        $this->access->assertAdmin($c->actorId);

        if (! array_key_exists($c->category, Catalog::BENEFICIARY_CATEGORIES)) {
            throw RuleViolation::invalid('Unknown beneficiary category.', 'category');
        }
        $label = trim($c->label);
        if ($c->category === 'region' && $label === '') {
            throw RuleViolation::invalid('Name the region.', 'label');
        }
        if ($c->category !== 'region') {
            $label = '';
        }
        if ($c->planned < 0 || $c->actual < 0) {
            throw RuleViolation::invalid('Counts cannot be negative.', 'actual');
        }

        $project = $this->access->managed($c->projectId);
        ProjectBeneficiaryReport::query()->updateOrCreate(
            ['project_id' => $project->id, 'category' => $c->category, 'label' => $label],
            ['planned' => $c->planned, 'actual' => $c->actual],
        );

        $payload = ['project_id' => $project->id, 'category' => $c->category, 'label' => $label, 'planned' => $c->planned, 'actual' => $c->actual];
        $this->audit->record($project->id, $c->actorId, 'beneficiaries.recorded', $payload,
            new BeneficiariesRecorded((string) $project->id, (string) $c->actorId, $payload));
    }
}
