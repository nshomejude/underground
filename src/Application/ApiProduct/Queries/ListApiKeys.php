<?php

declare(strict_types=1);

namespace Application\ApiProduct\Queries;

/** The member's keys plus what they may put on a new key. Handler returns an array of view data. */
final readonly class ListApiKeys
{
    public function __construct(public int $userId) {}
}
