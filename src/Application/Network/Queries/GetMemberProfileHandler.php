<?php

declare(strict_types=1);

namespace Application\Network\Queries;

use App\Models\Connection;
use App\Models\MemberProfile;
use App\Models\User;
use Application\Network\Support\ConnectionRelations;
use Application\Network\Support\DirectoryReadModel;
use Application\Network\Support\MatchRanker;
use Domain\Network\Access\MemberStandingReader;
use Domain\Network\Policies\NetworkAccessPolicy;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

final class GetMemberProfileHandler
{
    private const STRIP_SIZE = 12;

    public function __construct(
        private readonly DirectoryReadModel $directory,
        private readonly MatchRanker $matches,
        private readonly ConnectionRelations $relations,
        private readonly MemberStandingReader $members,
        private readonly NetworkAccessPolicy $access,
    ) {}

    public function __invoke(GetMemberProfile $query): MemberPage
    {
        $viewerStanding = $this->members->standing($query->viewerId) ?? throw RuleViolation::notFound('Member not found.');
        if (! $this->access->canUseNetwork($viewerStanding)) {
            throw RuleViolation::forbidden('The member network is open to approved members with a verified email address.');
        }

        $viewer = User::query()->findOrFail($query->viewerId);
        $profile = MemberProfile::query()->where('slug', $query->slug)->with('user')->first()
            ?? throw RuleViolation::notFound('Member not found.');

        $isSelf = $profile->user_id === $viewer->id;
        $relation = $isSelf ? ['state' => 'self', 'connection' => null] : $this->relations->between($viewer->id, (int) $profile->user_id);

        // Non-listed members are invisible, as are people who blocked the viewer.
        // A member the viewer blocked stays reachable so they can unblock.
        if (! $isSelf) {
            $target = $this->members->standing((int) $profile->user_id);
            $visible = $target !== null && $this->access->canBeListed($target) && $relation['state'] !== 'blocked_by_them';
            if (! $visible) {
                throw RuleViolation::notFound('Member not found.');
            }
        }

        $mine = $viewer->profile;
        $match = ! $isSelf && $mine !== null ? $this->matches->between($viewer, $mine, $profile) : ['score' => null, 'reasons' => []];
        $shared = ! $isSelf && $mine !== null ? $this->matches->sharedSectors($mine, $profile) : [];

        [$connections, $mutualIds, $connectionCount, $mutualCount] = $this->connectionsOf($profile->user, $viewer, $isSelf);
        $tiers = $this->directory->tierSlugs([$profile->user]);

        return new MemberPage(
            profile: $profile,
            isSelf: $isSelf,
            relation: $relation,
            conversation: $relation['connection']?->isAccepted() ? $relation['connection']->conversation : null,
            tier: $tiers[$profile->user_id] ?? null,
            tierNames: $this->directory->tierNames(),
            companyVerified: $profile->user->isCompanyVerified(),
            match: $match,
            shared: $shared,
            connections: $connections,
            mutualIds: $mutualIds,
            canConnect: $this->access->canConnect($viewerStanding),
            connectionCount: $connectionCount,
            mutualCount: $mutualCount,
        );
    }

    /**
     * Listed accepted connections of `$member`: a strip of at most
     * STRIP_SIZE profiles (mutual ones first), the mutual ids within that
     * strip, and the total and mutual counts — all computed in SQL.
     *
     * @return array{0: Collection<int, MemberProfile>, 1: list<int>, 2: int, 3: int}
     */
    private function connectionsOf(User $member, User $viewer, bool $isSelf): array
    {
        $base = $this->directory->listed()
            ->whereIn('member_profiles.user_id', $this->acceptedPartnerIds($member->id))
            ->when(! $isSelf, fn ($q) => $q->where('member_profiles.user_id', '!=', $viewer->id));

        $total = (clone $base)->count();
        if ($total === 0) {
            return [collect(), [], 0, 0];
        }

        if ($isSelf) {
            $strip = (clone $base)->with('user')->orderBy('member_profiles.display_name')->limit(self::STRIP_SIZE)->get();

            return [$strip, [], $total, 0];
        }

        $mine = $this->acceptedPartnerIds($viewer->id);
        $mutualCount = (clone $base)->whereIn('member_profiles.user_id', $mine)->count();

        $mutual = (clone $base)->whereIn('member_profiles.user_id', $mine)
            ->with('user')->orderBy('member_profiles.display_name')->limit(self::STRIP_SIZE)->get();
        $rest = $mutual->count() < self::STRIP_SIZE
            ? (clone $base)->whereNotIn('member_profiles.user_id', $mine)
                ->with('user')->orderBy('member_profiles.display_name')->limit(self::STRIP_SIZE - $mutual->count())->get()
            : collect();

        return [
            $mutual->concat($rest)->values(),
            $mutual->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all(),
            $total,
            $mutualCount,
        ];
    }

    /** Sub-query of the user ids `$userId` has an accepted connection with. */
    private function acceptedPartnerIds(int $userId): Builder
    {
        return Connection::query()->where('status', 'accepted')->where('requester_id', $userId)->select('addressee_id')
            ->union(Connection::query()->where('status', 'accepted')->where('addressee_id', $userId)->select('requester_id'))
            ->toBase();
    }
}
