<?php

declare(strict_types=1);

namespace Application\Analytics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds the analytics read models for one date from tables on the base branch only:
 * membership applications + tiers + member_profiles (members by tier, sector, region),
 * motions + votes (governance), connections (matchmaking) and api_usage (API product).
 * Rebuilding a date is idempotent: its rows are deleted and written again in one transaction.
 *
 * A member's join date is the approval time of their application (its updated_at once approved).
 */
final class Rollup
{
    public function __construct(private readonly Regions $regions) {}

    public function run(Carbon $date): void
    {
        $day = $date->copy()->startOfDay();
        $end = $day->copy()->endOfDay();

        DB::transaction(function () use ($day, $end): void {
            $this->members($day, $end);
            $this->activity($day, $end);
            $this->turnout();
        });
    }

    /** @return list<array{email: string, tier: string, rank: int, approved_at: Carbon}> */
    public function approvedMembers(?Carbon $asOf = null): array
    {
        $ranks = (array) config('network.tier_ranks', []);

        return DB::table('membership_applications as a')
            ->join('membership_tiers as t', 't.id', '=', 'a.tier_id')
            ->where('a.status', 'approved')
            ->when($asOf, fn ($q, $at) => $q->where('a.updated_at', '<=', $at))
            ->orderBy('a.id')
            ->get(['a.email', 'a.country', 'a.updated_at', 't.slug'])
            ->map(static fn (object $r): array => [
                'email' => mb_strtolower((string) $r->email),
                'country' => $r->country,
                'tier' => (string) $r->slug,
                'rank' => (int) ($ranks[$r->slug] ?? 1),
                'approved_at' => Carbon::parse($r->updated_at),
            ])->all();
    }

    private function members(Carbon $day, Carbon $end): void
    {
        $members = $this->approvedMembers($end);
        $profiles = $this->profilesByEmail(array_column($members, 'email'));
        $rows = [];

        foreach ($members as $m) {
            $profile = $profiles[$m['email']] ?? null;
            $isNew = $m['approved_at']->betweenIncluded($day, $end);
            $sectors = $profile['sectors'] ?? [];

            $this->tally($rows, 'tier', $m['tier'], $isNew);
            $this->tally($rows, 'region', $this->regions->of($profile['city'] ?? null, $profile['country'] ?? $m['country']), $isNew);
            foreach ($sectors === [] ? ['unspecified'] : $sectors as $sector) {
                $this->tally($rows, 'sector', (string) $sector, $isNew);
            }
        }

        DB::table('analytics_daily_members')->where('date', $day->toDateString())->delete();

        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            DB::table('analytics_daily_members')->insert(array_map(
                static fn (array $r): array => $r + ['date' => $day->toDateString()], $chunk,
            ));
        }
    }

    /** @param array<string, array<string, mixed>> $rows */
    private function tally(array &$rows, string $dimension, string $bucket, bool $isNew): void
    {
        $bucket = mb_substr($bucket, 0, 96);
        $key = $dimension.'|'.$bucket;
        $rows[$key] ??= ['dimension' => $dimension, 'bucket' => $bucket, 'new_count' => 0, 'total_count' => 0];
        $rows[$key]['total_count']++;
        if ($isNew) {
            $rows[$key]['new_count']++;
        }
    }

    /**
     * @param  list<string>  $emails
     * @return array<string, array{sectors: list<string>, city: ?string, country: ?string}>
     */
    private function profilesByEmail(array $emails): array
    {
        $out = [];

        foreach (array_chunk(array_unique($emails), 500) as $chunk) {
            DB::table('users as u')
                ->join('member_profiles as p', 'p.user_id', '=', 'u.id')
                ->whereIn('u.email', $chunk)
                ->get(['u.email', 'p.sectors', 'p.city', 'p.country'])
                ->each(function (object $r) use (&$out): void {
                    $sectors = is_string($r->sectors) ? json_decode($r->sectors, true) : $r->sectors;
                    $out[mb_strtolower((string) $r->email)] = [
                        'sectors' => array_values(array_unique(array_filter(array_map('strval', is_array($sectors) ? $sectors : [])))),
                        'city' => $r->city,
                        'country' => $r->country,
                    ];
                });
        }

        return $out;
    }

    private function activity(Carbon $day, Carbon $end): void
    {
        $between = [$day, $end];

        $usage = DB::table('api_usage_daily')->where('date', $day->toDateString());
        $api = (clone $usage)->exists()
            ? ['requests' => (int) (clone $usage)->sum('requests'), 'errors' => (int) (clone $usage)->sum('errors')]
            : [
                'requests' => DB::table('api_usage')->whereBetween('created_at', $between)->count(),
                'errors' => DB::table('api_usage')->whereBetween('created_at', $between)->where('status', '>=', 400)->count(),
            ];

        $metrics = [
            'membership.applications' => DB::table('membership_applications')->whereBetween('submitted_at', $between)->count(),
            'governance.votes' => DB::table('votes')->whereBetween('created_at', $between)->count(),
            'governance.motions_opened' => DB::table('motions')->whereBetween('opens_at', $between)->count(),
            'network.requests' => DB::table('connections')->whereBetween('created_at', $between)->count(),
            'network.collaborations' => DB::table('connections')->where('kind', 'collaborate')->whereBetween('created_at', $between)->count(),
            'network.accepted' => DB::table('connections')->where('status', 'accepted')->whereBetween('responded_at', $between)->count(),
            'api.requests' => $api['requests'],
            'api.errors' => $api['errors'],
        ];

        DB::table('analytics_daily_activity')->where('date', $day->toDateString())->delete();
        DB::table('analytics_daily_activity')->insert(array_map(
            static fn (string $metric, int $value): array => ['date' => $day->toDateString(), 'metric' => $metric, 'value' => $value],
            array_keys($metrics), $metrics,
        ));
    }

    /** Turnout per motion that has opened: votes cast over members whose tier may vote on it today. */
    private function turnout(): void
    {
        $ranks = array_count_values(array_column($this->approvedMembers(), 'rank'));
        $eligibleFrom = static function (int $minRank) use ($ranks): int {
            $n = 0;
            foreach ($ranks as $rank => $count) {
                $n += $rank >= $minRank ? $count : 0;
            }

            return $n;
        };

        $votes = DB::table('votes')->selectRaw('motion_id, count(*) as n')->groupBy('motion_id')->pluck('n', 'motion_id');

        DB::table('motions')->where('status', '!=', 'draft')->orderBy('id')->get(['id', 'title', 'status', 'min_tier_rank', 'opens_at', 'closes_at'])
            ->each(function (object $m) use ($votes, $eligibleFrom): void {
                $eligible = $eligibleFrom((int) $m->min_tier_rank);
                $cast = (int) ($votes[$m->id] ?? 0);

                DB::table('analytics_motion_turnout')->updateOrInsert(['motion_id' => $m->id], [
                    'title' => mb_substr((string) $m->title, 0, 255),
                    'status' => (string) $m->status,
                    'opens_at' => $m->opens_at,
                    'closes_at' => $m->closes_at,
                    'eligible_voters' => $eligible,
                    'votes_cast' => $cast,
                    'turnout_bp' => $eligible === 0 ? 0 : min(10000, intdiv($cast * 10000, $eligible)),
                    'rolled_up_at' => now(),
                ]);
            });
    }
}
