<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

use App\Models\User;
use App\Models\Vote;
use Application\Governance\Support\MemberMotionBuckets;
use Application\Governance\ViewModels\MemberMotionList;
use Domain\Governance\Policies\MotionPolicy;
use Domain\Governance\Services\MemberStandingProvider;

final readonly class ListMotionsForMemberHandler
{
    public function __construct(
        private MemberStandingProvider $standings,
        private MotionPolicy $policy,
    ) {}

    public function __invoke(ListMotionsForMember $query): MemberMotionList
    {
        $user = User::query()->findOrFail($query->userId);
        $standing = $this->standings->for($user->id);
        $rank = $standing->isAdmin ? 3 : $standing->tierRank;

        $open = MemberMotionBuckets::open($rank)->orderBy('closes_at')->get();
        $decided = MemberMotionBuckets::decided($rank)->latest('closed_at')->latest('id')->limit(30)->get();
        $mine = MemberMotionBuckets::mine($user->id)->latest()->get();

        $myVotes = Vote::query()->where('user_id', $user->id)
            ->whereIn('motion_id', $open->pluck('id')->merge($decided->pluck('id')))
            ->pluck('choice', 'motion_id');

        return new MemberMotionList($open, $decided, $mine, $myVotes, $this->policy->canCreate($standing));
    }
}
