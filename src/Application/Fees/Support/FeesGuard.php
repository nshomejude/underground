<?php

declare(strict_types=1);

namespace Application\Fees\Support;

use App\Models\User;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Shared\Api\StaffApiGuard;

/** Authorisation and the audit trail for the fees context. */
final class FeesGuard
{
    public function assertAdmin(int $actorId): User
    {
        $user = User::query()->find($actorId);
        if (! StaffApiGuard::isStaff($user)) {
            throw RuleViolation::forbidden('Only staff (with two-factor authentication) may do this.');
        }

        return $user;
    }

    /** Refunds move money: the finance gate (defined by the Payments context) applies. */
    public function assertFinance(int $actorId): User
    {
        $user = $this->assertAdmin($actorId);
        if (! StaffApiGuard::isFinance($user)) {
            throw RuleViolation::forbidden('Only finance staff may refund.');
        }

        return $user;
    }

    public function history(string $subjectType, string|int $subjectId, string $action, ?string $from, ?string $to, ?int $actorId, ?string $note = null): void
    {
        DB::table('fee_history')->insert([
            'subject_type' => $subjectType,
            'subject_id' => (string) $subjectId,
            'action' => $action,
            'from_value' => $from,
            'to_value' => $to,
            'actor_id' => $actorId,
            'note' => $note === null ? null : mb_substr($note, 0, 500),
            'created_at' => now(),
        ]);
    }
}
