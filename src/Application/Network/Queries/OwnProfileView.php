<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\MemberProfile;

final readonly class OwnProfileView
{
    /** @param  list<array{key: string, label: string, weight: int, done: bool, section: string}>  $checklist */
    public function __construct(
        public MemberProfile $profile,
        public array $checklist,
        public int $score,
        public bool $canUseNetwork,
        public bool $isMember,
        public bool $identityVerified,
    ) {}
}
