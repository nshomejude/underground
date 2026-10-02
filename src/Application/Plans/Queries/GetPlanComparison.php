<?php

declare(strict_types=1);

namespace Application\Plans\Queries;

/** The active plans, and, for a signed-in viewer, their current plan, pending request and what they may do. */
final readonly class GetPlanComparison
{
    public function __construct(public ?int $viewerId = null) {}
}
