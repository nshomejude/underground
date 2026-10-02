<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

use App\Models\Motion;
use Application\Governance\ViewModels\AdminMotionDetail;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Domain\Governance\Policies\MotionPolicy;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\Services\MemberStandingProvider;
use Domain\Governance\Services\MotionNarrative;

final readonly class GetMotionAdminHandler
{
    public function __construct(
        private MotionRepository $motions,
        private MotionPolicy $policy,
        private MemberStandingProvider $standings,
    ) {}

    public function __invoke(GetMotionAdmin $query): AdminMotionDetail
    {
        $snapshot = $this->motions->snapshot($query->motionId) ?? throw MotionRuleViolation::notFound();
        $viewer = $this->standings->for($query->viewerId);

        $motion = Motion::query()->findOrFail($snapshot->id)->loadCount('votes')->load('creator:id,name');

        return new AdminMotionDetail(
            motion: $motion,
            tally: $motion->isDecided() && is_array($motion->result) ? $motion->result : null,
            events: $motion->events()->with('user:id,name')->orderBy('id')->get(),
            voters: $this->policy->canSeeVoters($viewer, $snapshot)
                ? $motion->votes()->with('user:id,name')->orderBy('id')->get() : collect(),
            rules: MotionNarrative::rules($snapshot->quorum, $snapshot->weighted, $snapshot->isDecision(), $snapshot->passThreshold),
            canCancel: $this->policy->canCancel($viewer, $snapshot),
            canClose: $snapshot->isOpenNow(now()),
        );
    }
}
