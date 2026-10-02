<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

/** Staff delete a plan that no pending request points at. */
final readonly class DeletePlan
{
    public function __construct(public int $planId) {}
}
