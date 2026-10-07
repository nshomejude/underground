<?php

declare(strict_types=1);

namespace Application\Analytics\Queries;

use Application\Analytics\KAnonymity;
use Illuminate\Support\Facades\DB;

/**
 * Public figures from the rollups only: membership size and mix (buckets under k suppressed),
 * governance participation, matchmaking volume and project funding totals. No row-level data.
 */
final class GetTransparencyStatsHandler
{
    public function __construct(private readonly KAnonymity $k) {}

    /** @return array<string, mixed> */
    public function __invoke(GetTransparencyStats $query): array
    {
        $latest = DB::table('analytics_daily_members')->max('date');
        $mix = fn (string $dimension): array => $latest === null ? [] : DB::table('analytics_daily_members')
            ->where('date', $latest)->where('dimension', $dimension)->pluck('total_count', 'bucket')->map(fn ($v) => (int) $v)->all();

        $tiers = $mix('tier');
        $members = array_sum($tiers);
        $turnout = DB::table('analytics_motion_turnout')->where('status', 'closed')
            ->selectRaw('count(*) as n, coalesce(avg(turnout_bp), 0) as t')->first();
        $year = now()->startOfYear()->toDateString();
        $currency = (string) config('analytics.currency', 'XAF');
        $events = fn (string $metric) => DB::table('analytics_daily_events')->where('metric', $metric)->where('date', '>=', $year)->whereIn('currency', ['', $currency]);

        return [
            'as_of' => $latest === null ? null : substr((string) $latest, 0, 10),
            'k' => $this->k->threshold(),
            'members' => [
                'total' => $members < $this->k->threshold() ? null : $members,
                'by_tier' => $this->k->suppress($tiers),
                'by_sector' => $this->k->suppress($mix('sector')),
                'by_region' => $this->k->suppress($mix('region')),
            ],
            'governance' => [
                'motions_decided' => (int) ($turnout->n ?? 0),
                'average_turnout_percent' => round(((float) ($turnout->t ?? 0)) / 100, 1),
            ],
            'network' => [
                'connections_this_year' => (int) DB::table('analytics_daily_activity')->where('metric', 'network.accepted')->where('date', '>=', $year)->sum('value'),
            ],
            'projects' => [
                'currency' => $currency,
                'contributions_this_year_minor' => (int) $events('projects.contributions')->sum('amount_minor'),
                'expenses_this_year_minor' => (int) $events('projects.expenses')->sum('amount_minor'),
            ],
        ];
    }
}
