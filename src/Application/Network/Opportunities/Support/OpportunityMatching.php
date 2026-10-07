<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Support;

use App\Models\MemberProfile;
use Application\Network\Support\DirectoryReadModel;
use Domain\Network\Matching\MatchProfile;
use Domain\Network\Opportunities\OpportunityMatcher;
use Domain\Network\Opportunities\OpportunityRules;
use Domain\Network\Opportunities\OpportunityType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityRecord;

/** Matches opportunities to companies (and back), with the reasons for every match. */
final class OpportunityMatching
{
    public const CANDIDATE_CAP = 200;

    public function __construct(
        private readonly DirectoryReadModel $directory,
        private readonly OpportunityAccess $access,
        private readonly OpportunityMatcher $matcher,
    ) {}

    /**
     * Listed companies that fit an opportunity, best first (never the owner, never across a block).
     *
     * @return Collection<int, array{profile: MemberProfile, score: int, reasons: list<string>}>
     */
    public function companiesFor(OpportunityRecord $opportunity, int $limit = 20): Collection
    {
        $query = $this->directory->listedFor((int) $opportunity->member_id)->with('user');

        $sectors = (array) $opportunity->sectors;
        $roles = array_values(array_unique([...(array) ($opportunity->wanted_roles ?? []), ...$this->type($opportunity)->answeringRoles()]));
        if ($sectors !== [] || $roles !== []) {
            $query->where(function (Builder $w) use ($sectors, $roles): void {
                foreach ($sectors as $s) {
                    $w->orWhereJsonContains('member_profiles.sectors', $s);
                }
                foreach ($roles as $r) {
                    $w->orWhereJsonContains('member_profiles.supply_chain_roles', $r);
                }
            });
        }

        return $query->latest('member_profiles.updated_at')->limit(self::CANDIDATE_CAP)->get()
            ->map(fn (MemberProfile $p): array => ['profile' => $p] + $this->score($opportunity, $p))
            ->filter(fn (array $m): bool => $m['score'] > 0)
            ->sortByDesc(fn (array $m) => [$m['score'], $m['profile']->updated_at?->timestamp ?? 0])
            ->take($limit)
            ->values();
    }

    /**
     * Open opportunities by other members that fit the viewer's company, best first.
     *
     * @return Collection<int, array{opportunity: OpportunityRecord, score: int, reasons: list<string>}>
     */
    public function opportunitiesFor(int $viewerId, ?MemberProfile $mine, int $limit = 20): Collection
    {
        if ($mine === null) {
            return collect();
        }

        $query = $this->access->visibleTo($viewerId)
            ->where('opportunities.member_id', '!=', $viewerId)
            ->where('opportunities.status', OpportunityRules::STATUS_OPEN)
            ->where(fn (Builder $d) => $d->whereNull('opportunities.deadline')->orWhere('opportunities.deadline', '>=', now()->toDateString()));

        $sectors = (array) ($mine->sectors ?? []);
        if ($sectors !== []) {
            $query->where(function (Builder $w) use ($sectors, $mine): void {
                foreach ($sectors as $s) {
                    $w->orWhereJsonContains('opportunities.sectors', $s);
                }
                foreach ((array) ($mine->supply_chain_roles ?? []) as $r) {
                    $w->orWhereJsonContains('opportunities.wanted_roles', $r);
                }
            });
        }

        return $query->latest('opportunities.created_at')->limit(self::CANDIDATE_CAP)->get()
            ->map(fn (OpportunityRecord $o): array => ['opportunity' => $o] + $this->score($o, $mine))
            ->filter(fn (array $m): bool => $m['score'] > 0)
            ->sortByDesc(fn (array $m) => [$m['score'], $m['opportunity']->created_at?->timestamp ?? 0])
            ->take($limit)
            ->values();
    }

    /** @return array{score: int, reasons: list<string>} */
    public function score(OpportunityRecord $opportunity, ?MemberProfile $company): array
    {
        if ($company === null) {
            return ['score' => 0, 'reasons' => []];
        }

        return $this->matcher->score(
            $this->type($opportunity),
            array_values((array) $opportunity->sectors),
            array_values((array) ($opportunity->wanted_roles ?? [])),
            $opportunity->region,
            MatchProfile::fromArray($company->only([
                'sectors', 'supply_chain_roles', 'seeking_kinds', 'country', 'city', 'open_to_collaboration',
            ])),
        );
    }

    private function type(OpportunityRecord $opportunity): OpportunityType
    {
        return OpportunityType::from($opportunity->type);
    }
}
