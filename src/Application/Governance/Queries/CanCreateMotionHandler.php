<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

use Domain\Governance\Policies\MotionPolicy;
use Domain\Governance\Services\MemberStandingProvider;

final readonly class CanCreateMotionHandler
{
    public function __construct(
        private MotionPolicy $policy,
        private MemberStandingProvider $standings,
    ) {}

    public function __invoke(CanCreateMotion $query): bool
    {
        return $this->policy->canCreate($this->standings->for($query->userId));
    }
}
