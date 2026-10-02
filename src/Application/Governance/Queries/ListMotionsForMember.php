<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

/** The member's voting dashboard: open, decided and own drafts. Returns MemberMotionList. */
final readonly class ListMotionsForMember
{
    public function __construct(public int $userId) {}
}
