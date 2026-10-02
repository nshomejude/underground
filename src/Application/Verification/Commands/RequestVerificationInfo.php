<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\VerificationKind;

final readonly class RequestVerificationInfo
{
    public function __construct(public VerificationKind $kind, public int $verificationId, public int $reviewerId, public string $message) {}
}
