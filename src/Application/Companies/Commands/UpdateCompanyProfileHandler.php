<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

use Application\Companies\Support\CompanyAccess;
use Application\Companies\Support\CompanyProfile;
use Application\Companies\Support\CompanySectors;
use Domain\Companies\Events\CompanyUpdated;
use Shared\Outbox\Outbox;

final class UpdateCompanyProfileHandler
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly CompanySectors $sectors,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(UpdateCompanyProfile $command): void
    {
        $company = $this->access->manage($command->companyId, $command->actorId);

        $company->fill(CompanyProfile::columns($command->changes));
        $dirty = $company->isDirty();
        $company->save();

        $sectorsChanged = false;
        if ($command->sectors !== null) {
            $before = $this->sectors->slugsOf($company->id);
            $this->sectors->sync($company->id, $command->sectors);
            $sectorsChanged = $before !== $this->sectors->slugsOf($company->id);
        }

        if ($dirty || $sectorsChanged) {
            $this->outbox->record(new CompanyUpdated(
                $company->id, $company->ownerId(), $sectorsChanged && ! $dirty ? 'sectors' : 'profile', $command->actorId,
            ));
        }
    }
}
