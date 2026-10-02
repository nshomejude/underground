<?php

declare(strict_types=1);

namespace Application\Network\Support;

use App\Models\MemberProfile;
use App\Models\User;
use Domain\Network\Matching\MatchProfile;
use Domain\Network\Matching\MatchScorer;
use Illuminate\Support\Collection;

/** Ranks directory candidates against a viewer using the domain's MatchScorer. */
final class MatchRanker
{
    public const CANDIDATE_CAP = 200;

    public function __construct(
        private readonly DirectoryReadModel $directory,
        private readonly MatchScorer $scorer,
    ) {}

    /**
     * The best matches for a member, highest first.
     *
     * @return Collection<int, array{profile: MemberProfile, score: int, reasons: list<string>, tier: ?string}>
     */
    public function suggestions(User $viewer, int $limit = 6): Collection
    {
        $mine = $viewer->profile;
        if ($mine === null) {
            return collect();
        }

        $query = $this->directory->listedFor($viewer->id)->with('user');

        // Pre-filter: overlapping sectors or complementary roles, falling back to everyone
        // when the viewer has not described themselves yet.
        $sectors = (array) ($mine->sectors ?? []);
        $roles = $this->scorer->complementaryTo((array) ($mine->supply_chain_roles ?? []));
        if ($sectors !== [] || $roles !== []) {
            $query->where(function ($w) use ($sectors, $roles): void {
                foreach ($sectors as $s) {
                    $w->orWhereJsonContains('member_profiles.sectors', $s);
                }
                foreach ($roles as $r) {
                    $w->orWhereJsonContains('member_profiles.supply_chain_roles', $r);
                }
            });
        }

        $candidates = $query->latest('member_profiles.updated_at')->limit(self::CANDIDATE_CAP)->get();

        return $this->rank($viewer, $mine, $candidates)->take($limit)->values();
    }

    /**
     * Score and rank a set of candidate profiles against the viewer.
     *
     * @param  iterable<int, MemberProfile>  $candidates
     * @return Collection<int, array{profile: MemberProfile, score: int, reasons: list<string>, tier: ?string}>
     */
    public function rank(User $viewer, MemberProfile $mine, iterable $candidates, int $minScore = 1): Collection
    {
        $candidates = collect($candidates)->values();
        $tiers = $this->directory->tierSlugs(
            $candidates->map(fn (MemberProfile $p) => $p->user)->push($viewer)->filter()->unique('id'),
        );
        $mineRank = $this->rankOf($tiers[$viewer->id] ?? null);
        $mineProfile = $this->profileOf($mine);

        return $candidates
            ->map(function (MemberProfile $p) use ($mineProfile, $tiers, $mineRank): array {
                $slug = $tiers[$p->user_id] ?? null;
                $m = $this->scorer->score($mineProfile, $this->profileOf($p), $mineRank, $this->rankOf($slug));

                return ['profile' => $p, 'score' => $m['score'], 'reasons' => $m['reasons'], 'tier' => $slug];
            })
            ->filter(fn (array $m) => $m['score'] >= $minScore)
            ->sortByDesc(fn (array $m) => [$m['score'], $m['profile']->updated_at?->timestamp ?? 0])
            ->values();
    }

    /**
     * Attach score/reasons/tier to profiles without re-ranking them (for non-match sorts).
     *
     * @param  Collection<int, MemberProfile>  $profiles
     * @return Collection<int, array{profile: MemberProfile, score: ?int, reasons: list<string>, tier: ?string}>
     */
    public function decorate(User $viewer, ?MemberProfile $mine, Collection $profiles): Collection
    {
        $tiers = $this->directory->tierSlugs($profiles->map(fn (MemberProfile $p) => $p->user));
        $myTier = $mine ? ($this->directory->tierSlugs([$viewer])[$viewer->id] ?? null) : null;
        $mineProfile = $mine ? $this->profileOf($mine) : null;

        return $profiles->map(function (MemberProfile $p) use ($mineProfile, $tiers, $myTier): array {
            $slug = $tiers[$p->user_id] ?? null;
            $m = $mineProfile
                ? $this->scorer->score($mineProfile, $this->profileOf($p), $this->rankOf($myTier), $this->rankOf($slug))
                : ['score' => null, 'reasons' => []];

            return ['profile' => $p, 'score' => $m['score'], 'reasons' => $m['reasons'], 'tier' => $slug];
        })->values();
    }

    /** @return array{score: ?int, reasons: list<string>} */
    public function between(User $viewer, MemberProfile $mine, MemberProfile $other): array
    {
        $tiers = $this->directory->tierSlugs([$viewer, $other->user]);

        return $this->scorer->score(
            $this->profileOf($mine),
            $this->profileOf($other),
            $this->rankOf($tiers[$viewer->id] ?? null),
            $this->rankOf($tiers[$other->user_id] ?? null),
        );
    }

    /** @return list<string> */
    public function sharedSectors(MemberProfile $a, MemberProfile $b): array
    {
        return $this->scorer->sharedSectors($this->profileOf($a), $this->profileOf($b));
    }

    private function profileOf(MemberProfile $profile): MatchProfile
    {
        return MatchProfile::fromArray($profile->only([
            'sectors', 'supply_chain_roles', 'seeking_kinds', 'country', 'city', 'open_to_collaboration',
        ]));
    }

    private function rankOf(?string $slug): int
    {
        return $slug === null ? 0 : (int) config('network.tier_ranks.'.$slug, 1);
    }
}
