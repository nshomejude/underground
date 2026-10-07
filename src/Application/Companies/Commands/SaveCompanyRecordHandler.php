<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

use Application\Companies\Support\CompanyAccess;
use Application\Companies\Support\CompanyRecords;
use Domain\Companies\Events\CompanyUpdated;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;

final class SaveCompanyRecordHandler
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(SaveCompanyRecord $command): int
    {
        $model = CompanyRecords::model($command->kind);
        $company = $this->access->manage($command->companyId, $command->actorId);
        $columns = CompanyRecords::columns($command->kind, $command->data);

        if ($command->recordId === null) {
            if ($model::query()->where('company_id', $company->id)->count() >= CompanyRecords::LIMIT) {
                throw RuleViolation::conflict('This company already has the most records of this kind allowed.');
            }
            $record = $model::query()->create($columns + ['company_id' => $company->id]);
        } else {
            $record = $model::query()->where('company_id', $company->id)->whereKey($command->recordId)->first()
                ?? throw RuleViolation::notFound('Record not found.');
            $record->fill($columns)->save();
        }

        if ($command->kind === CompanyRecords::BRANCH && ($columns['is_headquarters'] ?? false)) {
            $model::query()->where('company_id', $company->id)->whereKeyNot($record->getKey())->update(['is_headquarters' => false]);
        }

        $this->outbox->record(new CompanyUpdated($company->id, $company->ownerId(), $command->kind, $command->actorId));

        return (int) $record->getKey();
    }
}
