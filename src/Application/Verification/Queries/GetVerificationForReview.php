<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

use Domain\Verification\VerificationKind;

/** One submission with everything the reviewer sees. Handler returns an array of view data. */
final readonly class GetVerificationForReview
{
    public function __construct(public VerificationKind $kind, public int $verificationId, public int $viewerId) {}
}
