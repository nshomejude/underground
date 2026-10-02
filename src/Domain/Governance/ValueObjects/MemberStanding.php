<?php

declare(strict_types=1);

namespace Domain\Governance\ValueObjects;

/** The facts about a member that voting rules depend on. Built from MemberAccess by an adapter. */
final readonly class MemberStanding
{
    public function __construct(
        public int $userId,
        public bool $isAdmin,
        public int $tierRank,
        public bool $identityVerified,
        public bool $networkAccess,
    ) {}
}
