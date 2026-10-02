<?php

declare(strict_types=1);

namespace Domain\Network\Access;

/** What the network rules need to know about a member, read once and passed to the policies. */
final readonly class MemberStanding
{
    public function __construct(
        public int $userId,
        public string $name,
        public string $email,
        public bool $isAdmin,
        public bool $emailVerified,
        /** The approved tier slug, or null when the member holds no approved membership. */
        public ?string $tierSlug,
        /** 0 = not a member; 1..3 = corporate affiliate .. sovereign partner. */
        public int $tierRank,
        public bool $identityVerified,
        /** 'members' or 'hidden' (profile visibility; 'members' when no profile exists yet). */
        public string $profileVisibility = 'members',
    ) {}
}
