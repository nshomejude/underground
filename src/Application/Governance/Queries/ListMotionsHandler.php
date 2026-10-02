<?php

declare(strict_types=1);

namespace Application\Governance\Queries;

use App\Models\Motion;
use App\Models\User;
use App\Models\Vote;
use Application\Governance\Support\MemberMotionBuckets;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Domain\Governance\Services\MemberStandingProvider;
use Illuminate\Support\Collection;

final readonly class ListMotionsHandler
{
    public function __construct(private MemberStandingProvider $standings) {}

    /** @return array{motions: Collection<int, Motion>, myVotes: Collection<int, string>, hasMore: bool} */
    public function __invoke(ListMotions $query): array
    {
        $user = User::query()->findOrFail($query->viewerId);
        $standing = $this->standings->for($user->id);
        $rank = $standing->isAdmin ? 3 : $standing->tierRank;

        $builder = match ($query->bucket) {
            'open' => MemberMotionBuckets::open($rank),
            'decided' => MemberMotionBuckets::decided($rank),
            'mine' => MemberMotionBuckets::mine($user->id),
            default => throw MotionRuleViolation::invalid('Unknown motion list: use open, decided or mine.', 'motion-list-invalid'),
        };

        $rows = $builder
            ->when($query->beforeId !== null, fn ($q) => $q->where('motions.id', '<', $query->beforeId))
            ->orderByDesc('motions.id')
            ->limit($query->limit + 1)
            ->get();

        $page = $rows->take($query->limit)->values();

        return [
            'motions' => $page,
            'myVotes' => Vote::query()->where('user_id', $user->id)->whereIn('motion_id', $page->pluck('id'))->pluck('choice', 'motion_id'),
            'hasMore' => $rows->count() > $query->limit,
        ];
    }
}
