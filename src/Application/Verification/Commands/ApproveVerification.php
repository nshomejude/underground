<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\VerificationKind;

/** Raises verification.identity.verified.v1 or verification.company.verified.v1. */
final readonly class ApproveVerification
{
    public function __construct(public VerificationKind $kind, public int $verificationId, public int $reviewerId, public ?string $notes = null) {}
}
