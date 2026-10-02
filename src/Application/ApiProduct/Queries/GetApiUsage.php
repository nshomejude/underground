<?php

declare(strict_types=1);

namespace Application\ApiProduct\Queries;

/** Quota position and usage breakdown for the member. Handler returns an array of view data. */
final readonly class GetApiUsage
{
    public function __construct(public int $userId, public int $days = 30) {}
}
