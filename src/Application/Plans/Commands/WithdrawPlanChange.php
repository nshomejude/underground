<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

/** A member takes back one of their own pending requests. */
final readonly class WithdrawPlanChange
{
    public function __construct(public int $userId, public int $requestId) {}
}
