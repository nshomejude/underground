<?php

declare(strict_types=1);

namespace Application\Verification\Commands;

use Domain\Verification\VerificationKind;

/** A reviewer opened a submitted item; it moves to "in review". No-op for own or non-submitted items. */
final readonly class MarkVerificationInReview
{
    public function __construct(public VerificationKind $kind, public int $verificationId, public int $reviewerId) {}
}
