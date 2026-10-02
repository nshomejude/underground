<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

/** Every plan (staff catalogue), or only the active ones. */
final readonly class ListPlans
{
    public function __construct(public bool $activeOnly = false) {}
}
