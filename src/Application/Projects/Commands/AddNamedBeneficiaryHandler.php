<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Projects\Models\ProjectBeneficiary;
use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class AddNamedBeneficiaryHandler
{
    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(AddNamedBeneficiary $c): int
    {
        $this->access->assertAdmin($c->actorId);
        if (trim($c->name) === '') {
            throw RuleViolation::invalid('Name the beneficiary.', 'name');
        }

        $project = $this->access->managed($c->projectId);
        $row = ProjectBeneficiary::query()->create([
            'project_id' => $project->id,
            'name' => trim($c->name),
            'company_id' => $c->companyId,
            'region' => $c->region,
            'consent_public' => $c->consentPublic,
        ]);

        $this->audit->record($project->id, $c->actorId, 'beneficiary.added', ['beneficiary_id' => $row->id, 'consent_public' => $c->consentPublic]);

        return (int) $row->id;
    }
}
