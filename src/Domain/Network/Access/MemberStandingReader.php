<?php

declare(strict_types=1);

namespace Domain\Network\Access;

interface MemberStandingReader
{
    public function standing(int $userId): ?MemberStanding;
}
