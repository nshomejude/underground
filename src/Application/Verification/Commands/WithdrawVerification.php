<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\VerificationKind;

/** Right to withdraw: removes all files and personal data; drafts disappear entirely. */
final readonly class WithdrawVerification
{
    public function __construct(public int $userId, public VerificationKind $kind) {}
}
