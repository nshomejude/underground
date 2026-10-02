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
use Illuminate\Support\Collection;

final class GetMemberProfileHandler
{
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

        [$connections, $mutualIds] = $this->connectionsOf($profile->user, $viewer, $isSelf);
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
        );
    }

    /**
     * Accepted connections of `$member` that are themselves listed, and which of
     * them the viewer also shares.
     *
     * @return array{0: Collection<int, MemberProfile>, 1: list<int>}
     */
    private function connectionsOf(User $member, User $viewer, bool $isSelf): array
    {
        $otherIds = Connection::query()->involving($member->id)->where('status', 'accepted')->get()
            ->map(fn (Connection $c) => $c->requester_id === $member->id ? $c->addressee_id : $c->requester_id)
            ->unique()->values();

        if ($otherIds->isEmpty()) {
            return [collect(), []];
        }

        $profiles = $this->directory->listed()->whereIn('member_profiles.user_id', $otherIds)
            ->with('user')->orderBy('member_profiles.display_name')->get()
            ->reject(fn (MemberProfile $p) => $p->user_id === $viewer->id && ! $isSelf)
            ->values();

        $mutual = [];
        if (! $isSelf) {
            $mine = Connection::query()->involving($viewer->id)->where('status', 'accepted')->get()
                ->map(fn (Connection $c) => $c->requester_id === $viewer->id ? $c->addressee_id : $c->requester_id);
            $mutual = $profiles->pluck('user_id')->intersect($mine)->values()->all();
        }

        return [$profiles, $mutual];
    }
}
