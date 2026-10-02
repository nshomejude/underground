<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

/** Per-kind verification status of a member. Handler returns VerificationStatusView. */
final readonly class GetVerificationStatus
{
    public function __construct(public int $userId) {}
}
