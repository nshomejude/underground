<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

/** Everything the member's verification hub page shows. Handler returns an array of view data. */
final readonly class GetVerificationHub
{
    public function __construct(public int $userId) {}
}
