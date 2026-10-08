<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

use Domain\Membership\Events\MemberAdministered;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Shared\Outbox\Outbox;

final class AssignAccountManagerHandler
{
    public function __construct(private readonly Outbox $outbox) {}

    public function __invoke(AssignAccountManager $command): void
    {
        $row = MemberRow::lock($command->reference);

        if ($command->managerId !== null && ! DB::table('users')->where('id', $command->managerId)->where('is_admin', true)->exists()) {
            throw RuleViolation::invalid('The account manager must be a staff member.', 'manager_id');
        }

        DB::table('membership_applications')->where('id', $row->id)->update([
            'account_manager_id' => $command->managerId,
            'updated_at' => now(),
        ]);

        $this->outbox->record(new MemberAdministered(MemberAdministered::ACCOUNT_MANAGER_ASSIGNED, $command->reference, (string) $command->adminId, [
            'from' => $row->account_manager_id === null ? null : (int) $row->account_manager_id,
            'to' => $command->managerId,
        ]));
    }
}
