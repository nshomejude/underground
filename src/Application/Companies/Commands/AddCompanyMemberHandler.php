<?php

declare(strict_types=1);

namespace Application\Companies\Commands;

use App\Models\User;
use Application\Companies\Support\CompanyAccess;
use Domain\Companies\Events\CompanyUpdated;
use Domain\Companies\ValueObjects\CompanyRole;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Companies\Models\CompanyMember;
use Shared\Outbox\Outbox;

final class AddCompanyMemberHandler
{
    public function __construct(
        private readonly CompanyAccess $access,
        private readonly Outbox $outbox,
    ) {}

    public function __invoke(AddCompanyMember $command): int
    {
        $company = $this->access->manageMembers($command->companyId, $command->actorId);

        $role = CompanyRole::tryFrom($command->role);
        if ($role === null || $role === CompanyRole::Owner) {
            throw RuleViolation::invalid('Choose admin or staff.', 'role');
        }

        $user = User::query()->where('email', mb_strtolower(trim($command->email)))->first()
            ?? throw RuleViolation::invalid('No account uses that email address. Ask them to register first.', 'email');

        if (CompanyMember::query()->where('user_id', $user->id)->lockForUpdate()->exists()) {
            throw RuleViolation::conflict('That user already acts for a company.', 'email');
        }

        CompanyMember::query()->create(['company_id' => $company->id, 'user_id' => $user->id, 'role' => $role->value]);
        $this->outbox->record(new CompanyUpdated($company->id, $company->ownerId(), 'members', $command->actorId));

        return $user->id;
    }
}
