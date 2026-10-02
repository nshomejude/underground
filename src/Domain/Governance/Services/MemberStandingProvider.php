<?php

declare(strict_types=1);

namespace Domain\Governance\Services;

use Domain\Governance\ValueObjects\MemberStanding;

/** Looks up the facts about a member that the voting rules need. */
interface MemberStandingProvider
{
    public function for(int $userId): MemberStanding;
}
