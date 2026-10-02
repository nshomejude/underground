<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

use Domain\Verification\VerificationKind;

/** One private document, for its owner or staff only. Handler returns VerificationDocument. */
final readonly class GetVerificationDocument
{
    public function __construct(public VerificationKind $kind, public int $verificationId, public string $slot, public int $requesterId) {}
}
