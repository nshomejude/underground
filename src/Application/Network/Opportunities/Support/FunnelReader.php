<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Support;

use Carbon\CarbonImmutable;
use Domain\Network\Opportunities\ScoreBand;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Matchmaking analytics computed from the source tables (impressions,
 * connections, opportunities, responses, deals) over a date range, with an
 * optional sector and region filter. Every query is bounded by indexed date
 * columns; per-row maths (medians) is capped at MEDIAN_SAMPLE rows.
 */
final class FunnelReader
{
    public const MEDIAN_SAMPLE = 5000;

    public const BREAKDOWN_SAMPLE = 20000;

    public function __construct(private readonly ScoreBand $bands) {}

    /**
     * @return array{impressions: int, requests: int, accepted: int, opportunities: int, responses: int,
     *               deals: int, won: int, lost: int, value_won: array<string, int>}
     */
    public function funnel(CarbonImmutable $from, CarbonImmutable $to, ?string $sector = null, ?string $region = null): array
    {
        [$start, $end] = [$from->startOfDay(), $to->endOfDay()];

        $impressions = DB::table('match_impressions as mi')->whereBetween('mi.shown_at', [$start, $end]);
        if ($sector !== null || $region !== null) {
            $impressions->where(function (Builder $w) use ($sector, $region): void {
                $w->where(fn (Builder $m) => $m->where('mi.subject_type', 'member')
                    ->whereExists(fn (Builder $p) => $this->profileFilter($p->select(DB::raw(1))->from('member_profiles as mp')
                        ->whereColumn('mp.user_id', 'mi.subject_id'), 'mp', $sector, $region)))
                    ->orWhere(fn (Builder $o) => $o->where('mi.subject_type', 'opportunity')
                        ->whereExists(fn (Builder $q) => $this->opportunityFilter($q->select(DB::raw(1))->from('opportunities as o')
                            ->whereColumn('o.id', 'mi.subject_id'), 'o', $sector, $region)));
            });
        }

        $requests = $this->connections($sector, $region)->whereBetween('c.created_at', [$start, $end]);
        $accepted = $this->connections($sector, $region)->where('c.status', 'accepted')->whereBetween('c.responded_at', [$start, $end]);

        $opportunities = $this->opportunityFilter(DB::table('opportunities as o'), 'o', $sector, $region)
            ->whereBetween('o.created_at', [$start, $end]);
        $responses = DB::table('opportunity_responses as r')->whereBetween('r.created_at', [$start, $end])
            ->whereExists(fn (Builder $q) => $this->opportunityFilter($q->select(DB::raw(1))->from('opportunities as o')
                ->whereColumn('o.id', 'r.opportunity_id'), 'o', $sector, $region));

        $deals = $this->deals($sector, $region)->whereBetween('d.created_at', [$start, $end]);
        $closed = $this->deals($sector, $region)->whereBetween('d.closed_at', [$start, $end]);

        return [
            'impressions' => $impressions->count(),
            'requests' => $requests->count(),
            'accepted' => $accepted->count(),
            'opportunities' => $opportunities->count(),
            'responses' => $responses->count(),
            'deals' => $deals->count(),
            'won' => (clone $closed)->where('d.stage', 'won')->count(),
            'lost' => (clone $closed)->where('d.stage', 'lost')->count(),
            'value_won' => (clone $closed)->where('d.stage', 'won')
                ->selectRaw('d.currency as currency, sum(d.value_minor) as total')->groupBy('d.currency')
                ->pluck('total', 'currency')->map(fn ($v): int => (int) $v)->sortKeys()->all(),
        ];
    }

    /** @return array{count: int, median_hours: ?float, average_hours: ?float} hours from request to answer */
    public function connectionResponseTimes(CarbonImmutable $from, CarbonImmutable $to, ?int $addresseeId = null): array
    {
        $rows = DB::table('connections')
            ->whereNotNull('responded_at')->whereIn('status', ['accepted', 'declined'])
            ->whereBetween('responded_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($addresseeId !== null, fn (Builder $q) => $q->where('addressee_id', $addresseeId))
            ->orderByDesc('responded_at')->limit(self::MEDIAN_SAMPLE)
            ->get(['created_at', 'responded_at']);

        return $this->durations($rows->map(fn ($r): float => max(0, CarbonImmutable::parse($r->responded_at)->getTimestamp()
            - CarbonImmutable::parse($r->created_at)->getTimestamp()) / 3600)->all());
    }

    /** @return array{count: int, median_hours: ?float, average_hours: ?float} hours from expression of interest to the owner's decision */
    public function opportunityResponseTimes(CarbonImmutable $from, CarbonImmutable $to, ?int $ownerId = null): array
    {
        $rows = DB::table('opportunity_responses as r')
            ->join('opportunities as o', 'o.id', '=', 'r.opportunity_id')
            ->whereNotNull('r.decided_at')
            ->whereBetween('r.decided_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($ownerId !== null, fn (Builder $q) => $q->where('o.member_id', $ownerId))
            ->orderByDesc('r.decided_at')->limit(self::MEDIAN_SAMPLE)
            ->get(['r.created_at', 'r.decided_at']);

        return $this->durations($rows->map(fn ($r): float => max(0, CarbonImmutable::parse($r->decided_at)->getTimestamp()
            - CarbonImmutable::parse($r->created_at)->getTimestamp()) / 3600)->all());
    }

    /**
     * Acceptance and usefulness per score band: the evidence for tuning the weights.
     *
     * @return array<string, array{impressions: int, requests: int, accepted: int, acceptance_rate: ?float, rated: int, useful: int, useful_rate: ?float}>
     */
    public function quality(CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$start, $end] = [$from->startOfDay(), $to->endOfDay()];
        $out = array_fill_keys(ScoreBand::ALL, ['impressions' => 0, 'requests' => 0, 'accepted' => 0, 'acceptance_rate' => null, 'rated' => 0, 'useful' => 0, 'useful_rate' => null]);

        foreach (DB::table('match_impressions')->whereBetween('shown_at', [$start, $end])
            ->selectRaw('score_band, count(*) as n')->groupBy('score_band')->get() as $row) {
            if (isset($out[$row->score_band])) {
                $out[$row->score_band]['impressions'] = (int) $row->n;
            }
        }

        // Connections store the raw score; band them here so a change of band bounds re-buckets history.
        foreach (DB::table('connections')->whereBetween('created_at', [$start, $end])->where('status', '!=', 'blocked')
            ->selectRaw("match_score, count(*) as n, sum(case when status = 'accepted' then 1 else 0 end) as acc")
            ->groupBy('match_score')->get() as $row) {
            $band = $this->bands->of($row->match_score === null ? null : (int) $row->match_score);
            $out[$band]['requests'] += (int) $row->n;
            $out[$band]['accepted'] += (int) $row->acc;
        }

        foreach (DB::table('match_feedback')->whereBetween('updated_at', [$start, $end])
            ->selectRaw('score_band, count(*) as n, sum(case when useful then 1 else 0 end) as ok')
            ->groupBy('score_band')->get() as $row) {
            if (isset($out[$row->score_band])) {
                $out[$row->score_band]['rated'] = (int) $row->n;
                $out[$row->score_band]['useful'] = (int) $row->ok;
            }
        }

        foreach ($out as $band => $r) {
            $out[$band]['acceptance_rate'] = $r['requests'] > 0 ? round($r['accepted'] / $r['requests'], 4) : null;
            $out[$band]['useful_rate'] = $r['rated'] > 0 ? round($r['useful'] / $r['rated'], 4) : null;
        }

        return $out;
    }

    /**
     * Opportunities, responses and won deals (with value) per region and per sector.
     * Sector lists are JSON, so they are counted in PHP over at most BREAKDOWN_SAMPLE rows.
     *
     * @return array{regions: list<array<string, mixed>>, sectors: list<array<string, mixed>>}
     */
    public function breakdown(CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$start, $end] = [$from->startOfDay(), $to->endOfDay()];
        $regions = [];
        $sectors = [];

        foreach (DB::table('opportunities')->whereBetween('created_at', [$start, $end])
            ->limit(self::BREAKDOWN_SAMPLE)->get(['region', 'sectors']) as $o) {
            $this->add($regions, $o->region ?: 'Unspecified', 'opportunities');
            foreach ($this->sectorsOf($o->sectors) as $s) {
                $this->add($sectors, $s, 'opportunities');
            }
        }

        foreach (DB::table('opportunity_responses as r')->join('opportunities as o', 'o.id', '=', 'r.opportunity_id')
            ->whereBetween('r.created_at', [$start, $end])->limit(self::BREAKDOWN_SAMPLE)->get(['o.region', 'o.sectors']) as $r) {
            $this->add($regions, $r->region ?: 'Unspecified', 'responses');
            foreach ($this->sectorsOf($r->sectors) as $s) {
                $this->add($sectors, $s, 'responses');
            }
        }

        foreach (DB::table('deals as d')->join('opportunities as o', 'o.id', '=', 'd.opportunity_id')
            ->where('d.stage', 'won')->whereBetween('d.closed_at', [$start, $end])
            ->limit(self::BREAKDOWN_SAMPLE)->get(['o.region', 'o.sectors', 'd.value_minor', 'd.currency']) as $d) {
            $this->add($regions, $d->region ?: 'Unspecified', 'won', (int) $d->value_minor, (string) $d->currency);
            foreach ($this->sectorsOf($d->sectors) as $s) {
                $this->add($sectors, $s, 'won', (int) $d->value_minor, (string) $d->currency);
            }
        }

        return ['regions' => $this->ranked($regions), 'sectors' => $this->ranked($sectors)];
    }

    /** @param  array<string, array<string, mixed>>  $bucket */
    private function add(array &$bucket, string $key, string $field, int $value = 0, ?string $currency = null): void
    {
        $bucket[$key] ??= ['key' => $key, 'opportunities' => 0, 'responses' => 0, 'won' => 0, 'value_won' => []];
        $bucket[$key][$field]++;
        if ($currency !== null) {
            $bucket[$key]['value_won'][$currency] = ($bucket[$key]['value_won'][$currency] ?? 0) + $value;
        }
    }

    /** @return list<string> */
    private function sectorsOf(mixed $json): array
    {
        $list = is_string($json) ? json_decode($json, true) : $json;

        return array_values(array_filter((array) $list, 'is_string'));
    }

    /**
     * @param  array<string, array<string, mixed>>  $bucket
     * @return list<array<string, mixed>>
     */
    private function ranked(array $bucket): array
    {
        $rows = array_values($bucket);
        usort($rows, static fn (array $a, array $b): int => [$b['won'], $b['opportunities'], $a['key']] <=> [$a['won'], $a['opportunities'], $b['key']]);

        return $rows;
    }

    /** @param  list<float>  $hours  @return array{count: int, median_hours: ?float, average_hours: ?float} */
    private function durations(array $hours): array
    {
        if ($hours === []) {
            return ['count' => 0, 'median_hours' => null, 'average_hours' => null];
        }
        sort($hours);
        $n = count($hours);
        $median = $n % 2 === 1 ? $hours[intdiv($n, 2)] : ($hours[$n / 2 - 1] + $hours[$n / 2]) / 2;

        return ['count' => $n, 'median_hours' => round($median, 2), 'average_hours' => round(array_sum($hours) / $n, 2)];
    }

    private function connections(?string $sector, ?string $region): Builder
    {
        $q = DB::table('connections as c')->where('c.status', '!=', 'blocked');
        if ($sector !== null || $region !== null) {
            $q->whereExists(fn (Builder $p) => $this->profileFilter($p->select(DB::raw(1))->from('member_profiles as mp')
                ->whereColumn('mp.user_id', 'c.addressee_id'), 'mp', $sector, $region));
        }

        return $q;
    }

    private function deals(?string $sector, ?string $region): Builder
    {
        $q = DB::table('deals as d');
        if ($sector !== null || $region !== null) {
            $q->where(function (Builder $w) use ($sector, $region): void {
                $w->whereExists(fn (Builder $o) => $this->opportunityFilter($o->select(DB::raw(1))->from('opportunities as o')
                    ->whereColumn('o.id', 'd.opportunity_id'), 'o', $sector, $region))
                    ->orWhere(fn (Builder $n) => $n->whereNull('d.opportunity_id')
                        ->whereExists(fn (Builder $p) => $this->profileFilter($p->select(DB::raw(1))->from('member_profiles as mp')
                            ->whereColumn('mp.user_id', 'd.owner_id'), 'mp', $sector, $region)));
            });
        }

        return $q;
    }

    private function opportunityFilter(Builder $q, string $alias, ?string $sector, ?string $region): Builder
    {
        if ($sector !== null) {
            $q->whereJsonContains($alias.'.sectors', $sector);
        }
        if ($region !== null) {
            $q->whereRaw('lower('.$alias.'.region) = ?', [mb_strtolower($region)]);
        }

        return $q;
    }

    private function profileFilter(Builder $q, string $alias, ?string $sector, ?string $region): Builder
    {
        if ($sector !== null) {
            $q->whereJsonContains($alias.'.sectors', $sector);
        }
        if ($region !== null) {
            $q->where(fn (Builder $w) => $w->whereRaw('lower('.$alias.'.country) = ?', [mb_strtolower($region)])
                ->orWhereRaw('lower('.$alias.'.city) = ?', [mb_strtolower($region)]));
        }

        return $q;
    }
}
