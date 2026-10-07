<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

use Application\Companies\Support\CompanyAccess;
use Domain\Companies\Events\CompanyUpdated;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Companies\Models\CompanyMember;
use Shared\Outbox\Outbox;

final class RemoveCompanyMemberHandler
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(RemoveCompanyMember $command): void
    {
        $company = $this->access->manageMembers($command->companyId, $command->actorId);

        $member = CompanyMember::query()->where('company_id', $company->id)->where('user_id', $command->userId)->lockForUpdate()->first()
            ?? throw RuleViolation::notFound('That user does not act for this company.');

        if ($member->role === 'owner') {
            throw RuleViolation::conflict('The owner cannot be removed.');
        }

        $member->delete();
        $this->outbox->record(new CompanyUpdated($company->id, $company->ownerId(), 'members', $command->actorId));
    }
}
