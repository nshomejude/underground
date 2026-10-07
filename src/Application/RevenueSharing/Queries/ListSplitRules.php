<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

/** Every version of every split rule, with the rule currently in force per purpose. */
final readonly class ListSplitRules
{
    public function __construct(public int $actorId) {}
}
