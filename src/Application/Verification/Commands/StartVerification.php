<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\VerificationKind;

/** Begin (or resume) a draft submission. Handler returns the verification id. */
final readonly class StartVerification
{
    public function __construct(public int $userId, public VerificationKind $kind) {}
}
