<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

/** A member asks to move to another plan. Handler returns the new request id. */
final readonly class RequestPlanChange
{
    public function __construct(
        public int $userId,
        public int $planId,
        public ?string $note = null,
        public ?int $amountCents = null,
    ) {}
}
