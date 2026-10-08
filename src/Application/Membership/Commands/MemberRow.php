<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;

/** Locks the approved application row that represents a member, or fails with 404. */
final class MemberRow
{
    public static function lock(string $reference): object
    {
        $row = DB::table('membership_applications')
            ->where('reference', $reference)
            ->lockForUpdate()
            ->first();

        if ($row === null || $row->status !== 'approved') {
            throw RuleViolation::notFound('Member not found.');
        }

        return $row;
    }
}
