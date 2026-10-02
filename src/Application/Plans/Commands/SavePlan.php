<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

/** Staff create (id null) or update a membership plan. Handler returns the plan id. */
final readonly class SavePlan
{
    /** @param  array<string, mixed>  $attributes  the membership_plans columns */
    public function __construct(public ?int $planId, public array $attributes) {}
}
