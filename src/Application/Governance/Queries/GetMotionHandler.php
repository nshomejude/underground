<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

use App\Models\Motion;
use App\Models\Vote;
use Application\Governance\ViewModels\MotionDetail;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Domain\Governance\Policies\MotionPolicy;
use Domain\Governance\Repositories\MotionRepository;
use Domain\Governance\Services\MemberStandingProvider;
use Domain\Governance\Services\MotionNarrative;
use Domain\Governance\Services\TallyCalculator;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Ballot secrecy lives here: results stay sealed until the motion closes (unless set to show live), and
 * the voter list is only ever built for non-anonymous motions, for the creator and staff.
 */
final readonly class GetMotionHandler
{
    private const VOTERS_PER_PAGE = 25;

    public function __construct(
        private MotionRepository $motions,
        private MotionPolicy $policy,
        private MemberStandingProvider $standings,
        private TallyCalculator $tally,
    ) {}

    public function __invoke(GetMotion $query): MotionDetail
    {
        $snapshot = $this->motions->snapshot($query->motionId) ?? throw MotionRuleViolation::notFound();
        $viewer = $this->standings->for($query->viewerId);

        if (! $this->policy->canView($viewer, $snapshot)) {
            throw MotionRuleViolation::notFound();
        }

        $motion = Motion::query()->findOrFail($snapshot->id);

        $tally = null;
        if ($this->policy->resultsVisible($snapshot)) {
            $tally = $motion->isDecided() && is_array($motion->result)
                ? $motion->result
                : $this->tally->tally($snapshot, $this->motions->ballots($snapshot->id));
        }

        $voters = $this->policy->canSeeVoters($viewer, $snapshot)
            ? $motion->votes()->with('user:id,name')->orderBy('id')->paginate(self::VOTERS_PER_PAGE, ['*'], 'page', max(1, $query->page))
            : new LengthAwarePaginator([], 0, self::VOTERS_PER_PAGE);

        return new MotionDetail(
            motion: $motion->loadCount('votes')->load('creator:id,name'),
            myVote: Vote::query()->where('motion_id', $motion->id)->where('user_id', $viewer->userId)->first(),
            tally: $tally,
            voters: $voters,
            canVote: $this->policy->canVote($viewer, $snapshot) && $snapshot->isOpenNow(now()),
            canEdit: $this->policy->canEdit($viewer, $snapshot),
            canCancel: $this->policy->canCancel($viewer, $snapshot),
            isCreator: $snapshot->createdBy === $viewer->userId,
            rules: MotionNarrative::rules($snapshot->quorum, $snapshot->weighted, $snapshot->isDecision(), $snapshot->passThreshold),
            body: MotionNarrative::bodyBlocks($motion->body),
        );
    }
}
