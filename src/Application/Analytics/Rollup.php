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

    /**
     * Approved members per tier rank (as of now), counted in SQL.
     *
     * @return array<int, int> rank => members
     */
    private function membersPerRank(): array
    {
        $ranks = (array) config('network.tier_ranks', []);
        $out = [];

        DB::table('membership_applications as a')
            ->join('membership_tiers as t', 't.id', '=', 'a.tier_id')
            ->where('a.status', 'approved')
            ->groupBy('t.slug')
            ->selectRaw('t.slug, count(*) as n')
            ->get()
            ->each(function (object $r) use ($ranks, &$out): void {
                $rank = (int) ($ranks[$r->slug] ?? 1);
                $out[$rank] = ($out[$rank] ?? 0) + (int) $r->n;
            });

        return $out;
    }

    /**
     * Members by tier, region and sector. The database aggregates the approved
     * applications (one row per tier x city x country x sector list, with total
     * and "approved that day" counts), so PHP only maps the few distinct
     * combinations to regions and sectors instead of loading every member.
     */
    private function members(Carbon $day, Carbon $end): void
    {
        $sectorsKey = DB::getDriverName() === 'pgsql' ? 'p.sectors::text' : 'p.sectors';
        $rows = [];

        $groups = DB::table('membership_applications as a')
            ->join('membership_tiers as t', 't.id', '=', 'a.tier_id')
            ->leftJoin('users as u', 'u.email', '=', 'a.email') // both stored lowercased
            ->leftJoin('member_profiles as p', 'p.user_id', '=', 'u.id')
            ->where('a.status', 'approved')
            ->where('a.updated_at', '<=', $end)
            ->groupBy('t.slug', 'p.city', DB::raw('coalesce(p.country, a.country)'), DB::raw($sectorsKey))
            ->selectRaw("t.slug as tier, p.city as city, coalesce(p.country, a.country) as country, {$sectorsKey} as sectors, count(*) as total, sum(case when a.updated_at >= ? then 1 else 0 end) as fresh", [$day])
            ->get();

        foreach ($groups as $g) {
            $total = (int) $g->total;
            $fresh = (int) $g->fresh;
            $sectors = $this->sectorsOf($g->sectors);

            $this->tally($rows, 'tier', (string) $g->tier, $total, $fresh);
            $this->tally($rows, 'region', $this->regions->of($g->city, $g->country), $total, $fresh);
            foreach ($sectors === [] ? ['unspecified'] : $sectors as $sector) {
                $this->tally($rows, 'sector', $sector, $total, $fresh);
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
    private function tally(array &$rows, string $dimension, string $bucket, int $total, int $fresh): void
    {
        $bucket = mb_substr($bucket, 0, 96);
        $key = $dimension.'|'.$bucket;
        $rows[$key] ??= ['dimension' => $dimension, 'bucket' => $bucket, 'new_count' => 0, 'total_count' => 0];
        $rows[$key]['total_count'] += $total;
        $rows[$key]['new_count'] += $fresh;
    }

    /** @return list<string> distinct, non-empty sector slugs of a stored profile sector list */
    private function sectorsOf(mixed $raw): array
    {
        $sectors = is_string($raw) ? json_decode($raw, true) : $raw;

        return array_values(array_unique(array_filter(array_map('strval', is_array($sectors) ? $sectors : []))));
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
        $ranks = $this->membersPerRank();
        $eligibleFrom = static function (int $minRank) use ($ranks): int {
            $n = 0;
            foreach ($ranks as $rank => $count) {
                $n += $rank >= $minRank ? $count : 0;
            }

            return $n;
        };

        // motions.votes_count (maintained by App\Models\Vote) replaces a GROUP BY over every vote ever cast.
        DB::table('motions')->where('status', '!=', 'draft')->orderBy('id')->get(['id', 'title', 'status', 'min_tier_rank', 'opens_at', 'closes_at', 'votes_count'])
            ->each(function (object $m) use ($eligibleFrom): void {
                $eligible = $eligibleFrom((int) $m->min_tier_rank);
                $cast = (int) $m->votes_count;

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
