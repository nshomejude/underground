<?php

declare(strict_types=1);

namespace Application\Analytics\Queries;

use Domain\Benefits\Ports\MemberTiers;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reads the analytics read models only (analytics_daily_*, analytics_motion_turnout).
 * Shape: section, from, to, summary (name => int), series (name => [date => int]),
 * breakdowns (name => [label => int]) and table (list of rows).
 */
final class GetAnalyticsHandler
{
    public function __construct(private readonly MemberTiers $tiers) {}

    /** @return array<string, mixed> */
    public function __invoke(GetAnalytics $query): array
    {
        if (! $this->tiers->isAdmin($query->actorId) && $this->tiers->rankOf($query->actorId) < 3) {
            throw RuleViolation::forbidden('Analytics are available to staff and partner-tier members.');
        }
        if (! in_array($query->section, GetAnalytics::SECTIONS, true)) {
            throw RuleViolation::notFound('Unknown analytics section.');
        }

        $from = Carbon::parse($query->from)->startOfDay();
        $to = Carbon::parse($query->to)->startOfDay();
        if ($from->gt($to)) {
            throw RuleViolation::invalid('"from" must be on or before "to".', 'from');
        }
        if ($from->diffInDays($to) > (int) config('analytics.max_range_days', 366)) {
            throw RuleViolation::invalid('The date range is too long.', 'from');
        }

        $data = match ($query->section) {
            'membership' => $this->membership($from, $to),
            'governance' => $this->governance($from, $to),
            'network' => $this->network($from, $to),
            'finance' => $this->finance($from, $to),
            'api' => $this->api($from, $to),
        };

        return ['section' => $query->section, 'from' => $from->toDateString(), 'to' => $to->toDateString()]
            + $data + ['summary' => [], 'series' => [], 'breakdowns' => [], 'table' => []];
    }

    /** @return array<string, mixed> */
    private function membership(Carbon $from, Carbon $to): array
    {
        $tiers = DB::table('analytics_daily_members')->where('dimension', 'tier')->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
        $total = (clone $tiers)->selectRaw('date, sum(total_count) as v')->groupBy('date')->pluck('v', 'date');
        $new = (clone $tiers)->selectRaw('date, sum(new_count) as v')->groupBy('date')->pluck('v', 'date');

        $latest = DB::table('analytics_daily_members')->where('date', '<=', $to->toDateString())->max('date');
        $mix = fn (string $dimension): array => $latest === null ? [] : DB::table('analytics_daily_members')
            ->where('date', $latest)->where('dimension', $dimension)->orderByDesc('total_count')->orderBy('bucket')
            ->pluck('total_count', 'bucket')->map(fn ($v) => (int) $v)->all();

        $tierMix = $mix('tier');

        return [
            'summary' => [
                'members' => array_sum($tierMix),
                'new_members' => (int) array_sum($new->all()),
                'applications' => $this->activitySum('membership.applications', $from, $to),
            ],
            'series' => ['members' => $this->fill($total, $from, $to), 'new_members' => $this->fill($new, $from, $to)],
            'breakdowns' => ['tier' => $tierMix, 'sector' => $mix('sector'), 'region' => $mix('region')],
            'as_of' => $latest === null ? null : Carbon::parse($latest)->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private function governance(Carbon $from, Carbon $to): array
    {
        $motions = DB::table('analytics_motion_turnout')
            ->where(fn ($q) => $q->whereBetween('opens_at', [$from, $to->copy()->endOfDay()])->orWhereBetween('closes_at', [$from, $to->copy()->endOfDay()]))
            ->orderByDesc('opens_at')->limit(100)
            ->get(['motion_id', 'title', 'status', 'opens_at', 'closes_at', 'eligible_voters', 'votes_cast', 'turnout_bp'])
            ->map(fn (object $r): array => [
                'motion_id' => (int) $r->motion_id, 'title' => $r->title, 'status' => $r->status,
                'opens_at' => $r->opens_at === null ? null : Carbon::parse($r->opens_at)->toIso8601String(),
                'closes_at' => $r->closes_at === null ? null : Carbon::parse($r->closes_at)->toIso8601String(),
                'eligible_voters' => (int) $r->eligible_voters, 'votes_cast' => (int) $r->votes_cast, 'turnout_bp' => (int) $r->turnout_bp,
            ])->all();

        return [
            'summary' => [
                'motions' => count($motions),
                'votes' => $this->activitySum('governance.votes', $from, $to),
                'average_turnout_bp' => $motions === [] ? 0 : intdiv(array_sum(array_column($motions, 'turnout_bp')), count($motions)),
                'proposals' => $this->eventSum('governance.proposals', $from, $to)['count'],
                'petition_signatures' => $this->eventSum('petitions.signatures', $from, $to)['count'],
            ],
            'series' => [
                'votes' => $this->activitySeries('governance.votes', $from, $to),
                'motions_opened' => $this->activitySeries('governance.motions_opened', $from, $to),
            ],
            'table' => $motions,
        ];
    }

    /** @return array<string, mixed> */
    private function network(Carbon $from, Carbon $to): array
    {
        $requests = $this->activitySum('network.requests', $from, $to);
        $accepted = $this->activitySum('network.accepted', $from, $to);
        $won = $this->eventSum('network.opportunities_won', $from, $to);

        return [
            'summary' => [
                'requests' => $requests,
                'accepted' => $accepted,
                'collaborations' => $this->activitySum('network.collaborations', $from, $to),
                'acceptance_rate_bp' => $requests === 0 ? 0 : min(10000, intdiv($accepted * 10000, $requests)),
                'opportunities' => $this->eventSum('network.opportunities', $from, $to)['count'],
                'opportunities_won' => $won['count'],
                'opportunities_won_value_minor' => $won['amount'],
            ],
            'series' => [
                'requests' => $this->activitySeries('network.requests', $from, $to),
                'accepted' => $this->activitySeries('network.accepted', $from, $to),
                'collaborations' => $this->activitySeries('network.collaborations', $from, $to),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function finance(Carbon $from, Carbon $to): array
    {
        $paid = $this->eventSum('dues.paid', $from, $to);
        $issued = $this->eventSum('dues.issued', $from, $to);
        $payments = $this->eventSum('payments.succeeded', $from, $to);
        $contributions = $this->eventSum('projects.contributions', $from, $to);
        $expenses = $this->eventSum('projects.expenses', $from, $to);

        return [
            'currency' => $this->currency(),
            'summary' => [
                'payments' => $payments['count'],
                'payments_amount_minor' => $payments['amount'],
                'payments_failed' => $this->eventSum('payments.failed', $from, $to)['count'],
                'refunds_amount_minor' => $this->eventSum('payments.refunded', $from, $to)['amount'],
                'dues_issued_minor' => $issued['amount'],
                'dues_paid_minor' => $paid['amount'],
                'dues_collection_rate_bp' => $issued['amount'] === 0 ? 0 : min(10000, intdiv($paid['amount'] * 10000, $issued['amount'])),
                'plan_activations' => $this->eventSum('plans.activated', $from, $to)['count'],
                'project_contributions' => $contributions['count'],
                'project_contributions_minor' => $contributions['amount'],
                'project_expenses_minor' => $expenses['amount'],
                'companies_registered' => $this->eventSum('companies.registered', $from, $to)['count'],
                'benefits_claimed' => $this->eventSum('benefits.claimed', $from, $to)['count'],
                'benefits_redeemed' => $this->eventSum('benefits.redeemed', $from, $to)['count'],
            ],
            'series' => [
                'payments_amount_minor' => $this->eventSeries('payments.succeeded', $from, $to, 'amount_minor'),
                'dues_paid_minor' => $this->eventSeries('dues.paid', $from, $to, 'amount_minor'),
                'project_contributions_minor' => $this->eventSeries('projects.contributions', $from, $to, 'amount_minor'),
            ],
            'breakdowns' => [
                'payments_by_channel' => $this->eventBuckets('payments.succeeded', $from, $to),
                'contributions_by_project' => $this->eventBuckets('projects.contributions', $from, $to),
                'companies_by_region' => $this->eventBuckets('companies.registered', $from, $to, 'count'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function api(Carbon $from, Carbon $to): array
    {
        return [
            'summary' => ['requests' => $this->activitySum('api.requests', $from, $to), 'errors' => $this->activitySum('api.errors', $from, $to)],
            'series' => ['requests' => $this->activitySeries('api.requests', $from, $to), 'errors' => $this->activitySeries('api.errors', $from, $to)],
        ];
    }

    private function currency(): string
    {
        return (string) config('analytics.currency', 'XAF');
    }

    private function activitySum(string $metric, Carbon $from, Carbon $to): int
    {
        return (int) DB::table('analytics_daily_activity')->where('metric', $metric)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->sum('value');
    }

    /** @return array<string, int> */
    private function activitySeries(string $metric, Carbon $from, Carbon $to): array
    {
        return $this->fill(
            DB::table('analytics_daily_activity')->where('metric', $metric)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->pluck('value', 'date'),
            $from, $to,
        );
    }

    /** Amounts are in the reporting currency only (count metrics carry no currency). @return array{count: int, amount: int} */
    private function eventSum(string $metric, Carbon $from, Carbon $to): array
    {
        $row = $this->events($metric, $from, $to)->selectRaw('coalesce(sum(count), 0) as c, coalesce(sum(amount_minor), 0) as a')->first();

        return ['count' => (int) ($row->c ?? 0), 'amount' => (int) ($row->a ?? 0)];
    }

    /** @return array<string, int> */
    private function eventSeries(string $metric, Carbon $from, Carbon $to, string $column): array
    {
        return $this->fill($this->events($metric, $from, $to)->selectRaw("date, sum({$column}) as v")->groupBy('date')->pluck('v', 'date'), $from, $to);
    }

    /** @return array<string, int> */
    private function eventBuckets(string $metric, Carbon $from, Carbon $to, string $by = 'amount_minor'): array
    {
        return $this->events($metric, $from, $to)->selectRaw("bucket, sum({$by}) as v")->groupBy('bucket')->orderByDesc('v')->limit(20)
            ->pluck('v', 'bucket')->mapWithKeys(fn ($v, $k) => [($k === '' ? 'unspecified' : (string) $k) => (int) $v])->all();
    }

    private function events(string $metric, Carbon $from, Carbon $to): Builder
    {
        return DB::table('analytics_daily_events')->where('metric', $metric)
            ->whereIn('currency', ['', $this->currency()])
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
    }

    /**
     * Every date in the range, 0 where there is no row. Dates are normalised to Y-m-d (PG returns dates as strings, sqlite too).
     *
     * @param  iterable<mixed, mixed>  $values
     * @return array<string, int>
     */
    private function fill(iterable $values, Carbon $from, Carbon $to): array
    {
        $byDate = [];
        foreach ($values as $date => $v) {
            $byDate[substr((string) $date, 0, 10)] = (int) $v;
        }

        $out = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $out[$d->toDateString()] = $byDate[$d->toDateString()] ?? 0;
        }

        return $out;
    }
}
