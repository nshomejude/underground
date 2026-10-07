<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

/** The member's current paid plan (if any) and their subscription history. */
final readonly class GetMySubscriptions
{
    public function __construct(public int $userId) {}
}
