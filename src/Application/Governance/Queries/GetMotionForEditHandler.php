<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

use App\Models\Motion;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Domain\Governance\Policies\MotionPolicy;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\Services\MemberStandingProvider;

final readonly class GetMotionForEditHandler
{
    public function __construct(
        private MotionRepository $motions,
        private MotionPolicy $policy,
        private MemberStandingProvider $standings,
    ) {}

    public function __invoke(GetMotionForEdit $query): Motion
    {
        $snapshot = $this->motions->snapshot($query->motionId) ?? throw MotionRuleViolation::notFound();

        $this->policy->assertCanEdit($this->standings->for($query->actorId), $snapshot);

        return Motion::query()->findOrFail($snapshot->id);
    }
}
