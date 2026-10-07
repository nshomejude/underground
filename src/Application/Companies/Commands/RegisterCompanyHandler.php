<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

use Application\Companies\Support\CompanyAccess;
use Application\Companies\Support\CompanyProfile;
use Application\Companies\Support\CompanySectors;
use Application\Companies\Support\Slugs;
use Domain\Companies\Events\CompanyRegistered;
use Domain\Companies\ValueObjects\CompanyStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Companies\Models\Company;
use Infrastructure\Companies\Models\CompanyMember;
use Shared\Outbox\Outbox;

final class RegisterCompanyHandler
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly CompanySectors $sectors,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(RegisterCompany $command): int
    {
        $ownerId = $command->ownerUserId ?? $command->actorId;

        if ($ownerId !== $command->actorId) {
            $this->access->adminOnly($command->actorId);
        }

        $status = CompanyStatus::tryFrom($command->status) ?? throw RuleViolation::invalid('Unknown status.', 'status');
        if ($status !== CompanyStatus::Active) {
            $this->access->adminOnly($command->actorId);
        }

        if (CompanyMember::query()->where('user_id', $ownerId)->lockForUpdate()->exists()) {
            throw RuleViolation::conflict('This user already acts for a company.', 'legal_name');
        }

        $columns = CompanyProfile::columns($command->profile);
        if (! isset($columns['legal_name'])) {
            throw RuleViolation::invalid('The legal name is required.', 'legal_name');
        }

        $company = Company::query()->create($columns + [
            'slug' => Slugs::unique((string) ($columns['trade_name'] ?? $columns['legal_name'])),
            'status' => $status->value,
            'created_by' => $command->actorId,
        ]);

        CompanyMember::query()->create(['company_id' => $company->id, 'user_id' => $ownerId, 'role' => 'owner']);

        if ($command->sectors !== []) {
            $this->sectors->sync($company->id, $command->sectors);
        }

        $this->outbox->record(new CompanyRegistered(
            $company->id, $ownerId, $company->legal_name, $this->sectors->slugsOf($company->id), $company->region, $command->actorId,
        ));

        return $company->id;
    }
}
