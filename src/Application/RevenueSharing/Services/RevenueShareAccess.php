<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Services;

use App\Models\User;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Who may see what:
 *  - finance staff (the `finance` gate): everything, and every write;
 *  - an operator user (revenue_share_operators, role "operator"): read-only,
 *    aggregates plus its own beneficiary's statement and settlements.
 */
final class RevenueShareAccess
{
    /** @return array{user: User, finance: bool, beneficiary_id: ?int} */
    public function viewer(?int $actorId): array
    {
        $user = $actorId === null ? null : User::query()->find($actorId);
        if (! $user instanceof User) {
            throw RuleViolation::forbidden('Revenue-share access is required.');
        }
        if (Gate::forUser($user)->allows('finance')) {
            return ['user' => $user, 'finance' => true, 'beneficiary_id' => null];
        }

        $beneficiary = self::operatorBeneficiary($user->id);
        if ($beneficiary === null) {
            throw RuleViolation::forbidden('Revenue-share access is required.');
        }

        return ['user' => $user, 'finance' => false, 'beneficiary_id' => $beneficiary];
    }

    public function finance(?int $actorId): User
    {
        $viewer = $this->viewer($actorId);
        if (! $viewer['finance']) {
            throw RuleViolation::forbidden('Finance access is required.');
        }

        return $viewer['user'];
    }

    public static function operatorBeneficiary(int $userId): ?int
    {
        $id = DB::table('revenue_share_operators')->where('user_id', $userId)->value('beneficiary_id');

        return $id === null ? null : (int) $id;
    }
}
