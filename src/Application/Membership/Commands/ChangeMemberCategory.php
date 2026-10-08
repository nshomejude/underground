<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

/** Bus entry point (audited) for the existing AssignMembershipTier action on a member. */
final readonly class ChangeMemberCategory
{
    public function __construct(public string $reference, public string $tierSlug, public int $adminId) {}
}
