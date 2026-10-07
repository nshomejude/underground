<?php

declare(strict_types=1);

namespace Application\Investment\Queries;

/** All rounds (any status) of the company the user acts for. */
final readonly class ListMyOpportunities
{
    public function __construct(public int $userId) {}
}
