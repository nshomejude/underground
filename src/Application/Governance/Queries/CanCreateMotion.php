<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

/** Whether the member may open motions (staff, or identity-verified members of the minimum rank). Returns bool. */
final readonly class CanCreateMotion
{
    public function __construct(public int $userId) {}
}
