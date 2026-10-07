<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

use Application\Companies\Support\CompanyAccess;
use Application\Companies\Support\CompanyRecords;
use Domain\Companies\Events\CompanyUpdated;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;

final class RemoveCompanyRecordHandler
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(RemoveCompanyRecord $command): void
    {
        $model = CompanyRecords::model($command->kind);
        $company = $this->access->manage($command->companyId, $command->actorId);

        $deleted = $model::query()->where('company_id', $company->id)->whereKey($command->recordId)->delete();
        if ($deleted === 0) {
            throw RuleViolation::notFound('Record not found.');
        }

        $this->outbox->record(new CompanyUpdated($company->id, $company->ownerId(), $command->kind, $command->actorId));
    }
}
