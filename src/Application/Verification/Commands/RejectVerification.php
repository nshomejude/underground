<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\VerificationKind;

/** Raises verification.rejected.v1. */
final readonly class RejectVerification
{
    public function __construct(
        public VerificationKind $kind,
        public int $verificationId,
        public int $reviewerId,
        public string $reasonKey,
        public ?string $message = null,
        public ?string $notes = null,
    ) {}
}
