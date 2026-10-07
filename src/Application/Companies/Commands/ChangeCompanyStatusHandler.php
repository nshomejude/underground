<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

use Application\Companies\Support\CompanyAccess;
use Domain\Companies\Events\CompanyUpdated;
use Domain\Companies\ValueObjects\CompanyStatus;
use Domain\Shared\Exceptions\RuleViolation;
use Shared\Outbox\Outbox;

final class ChangeCompanyStatusHandler
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(ChangeCompanyStatus $command): void
    {
        $this->access->adminOnly($command->actorId);
        $company = $this->access->find($command->companyId, lock: true);

        $to = CompanyStatus::tryFrom($command->status) ?? throw RuleViolation::invalid('Unknown status.', 'status');
        $company->statusEnum()->assertCanMoveTo($to);

        $company->forceFill(['status' => $to->value])->save();
        $this->outbox->record(new CompanyUpdated($company->id, $company->ownerId(), 'status', $command->actorId));
    }
}
