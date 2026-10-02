<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\VerificationKind;

/** Move a complete draft into the review queue. Raises verification.submitted.v1. */
final readonly class SubmitVerification
{
    public function __construct(public int $userId, public VerificationKind $kind) {}
}
