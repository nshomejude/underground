<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Queries;

use Application\Network\Opportunities\Support\FunnelReader;
use Application\Network\Support\ViewerStatus;
use Domain\Network\Opportunities\DealStage;
use Illuminate\Support\Facades\DB;

final class MyMatchmakingStatsHandler
{
    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly FunnelReader $reader,
    ) {}

    /** @return array<string, mixed> */
    public function __invoke(MyMatchmakingStats $query): array
    {
        $this->viewers->requireNetworkAccess($query->viewerId);
        [$from, $to] = MatchmakingAnalyticsHandler::range($query->from, $query->to);
        [$start, $end] = [$from->startOfDay(), $to->endOfDay()];
        $me = $query->viewerId;

        $connections = DB::table('connections')->where('status', '!=', 'blocked');
        $deals = DB::table('deals')->where(fn ($w) => $w->where('owner_id', $me)->orWhere('counterparty_id', $me));

        $stages = array_fill_keys(DealStage::values(), 0);
        foreach ((clone $deals)->selectRaw('stage, count(*) as n')->groupBy('stage')->pluck('n', 'stage') as $stage => $n) {
            $stages[$stage] = (int) $n;
        }

        $requestsSent = (clone $connections)->where('requester_id', $me)->whereBetween('created_at', [$start, $end])->count();
        $acceptedSent = (clone $connections)->where('requester_id', $me)->where('status', 'accepted')->whereBetween('created_at', [$start, $end])->count();

        return [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'matches_shown_to_me' => DB::table('match_impressions')->where('viewer_id', $me)->whereBetween('shown_at', [$start, $end])->count(),
            'times_i_was_suggested' => DB::table('match_impressions')->where('subject_type', 'member')->where('subject_id', $me)->whereBetween('shown_at', [$start, $end])->count(),
            'requests_sent' => $requestsSent,
            'requests_received' => (clone $connections)->where('addressee_id', $me)->whereBetween('created_at', [$start, $end])->count(),
            'accepted' => (clone $connections)->where('status', 'accepted')->whereBetween('responded_at', [$start, $end])
                ->where(fn ($w) => $w->where('requester_id', $me)->orWhere('addressee_id', $me))->count(),
            'my_acceptance_rate' => MatchmakingAnalyticsHandler::rate($acceptedSent, $requestsSent),
            'opportunities_posted' => DB::table('opportunities')->where('member_id', $me)->whereBetween('created_at', [$start, $end])->count(),
            'responses_received' => DB::table('opportunity_responses as r')->join('opportunities as o', 'o.id', '=', 'r.opportunity_id')
                ->where('o.member_id', $me)->whereBetween('r.created_at', [$start, $end])->count(),
            'responses_sent' => DB::table('opportunity_responses')->where('responder_id', $me)->whereBetween('created_at', [$start, $end])->count(),
            'deals_by_stage' => $stages,
            'value_won' => (clone $deals)->where('stage', 'won')->whereBetween('closed_at', [$start, $end])
                ->selectRaw('currency, sum(value_minor) as total')->groupBy('currency')
                ->pluck('total', 'currency')->map(fn ($v): int => (int) $v)->sortKeys()->all(),
            'my_response_time' => $this->reader->connectionResponseTimes($from, $to, $me),
        ];
    }
}
