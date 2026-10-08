<?php

declare(strict_types=1);

namespace Application\Membership\Commands;

use Domain\Membership\ValueObjects\MemberStanding;

/** Staff suspend, reinstate, revoke or archive an approved member (reason mandatory). */
final readonly class ChangeMemberStanding
{
    public function __construct(
        public string $reference,
        public MemberStanding $standing,
        public string $reason,
        public int $adminId,
    ) {}
}
