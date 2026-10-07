<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Opportunities;

use Application\Network\Opportunities\Commands\RateMatch;
use Application\Network\Opportunities\Queries\GetMatchedOpportunities;
use Application\Network\Queries\GetMatches;
use Application\Network\Support\ProfilePresenter;
use Domain\Network\Opportunities\ScoreBand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Interfaces\Http\Api\V1\Network\Resources;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Explainable match suggestions (members and opportunities) and feedback on them. */
final class MatchController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly ProfilePresenter $presenter,
        private readonly ScoreBand $bands,
    ) {}

    /** Members suggested for the key owner, with score, band and the reasons ("why matched"). */
    public function members(Request $request): JsonResponse
    {
        $limit = max(1, min(50, (int) $request->query('limit', 12)));
        $page = $this->queries->ask(new GetMatches((int) $request->user()->id, $limit, 'api'));

        return response()->json(['data' => $page->cards->map(fn (array $card) => [
            'type' => 'member',
            'member' => Resources::member($this->presenter->publicPayload($card['profile'])),
            'score' => $card['score'],
            'band' => $this->bands->of($card['score']),
            'reasons' => $card['reasons'],
        ])->all()]);
    }

    /** Open opportunities that fit the key owner's company. */
    public function opportunities(Request $request): JsonResponse
    {
        $limit = max(1, min(50, (int) $request->query('limit', 20)));
        $viewer = (int) $request->user()->id;
        $matches = $this->queries->ask(new GetMatchedOpportunities($viewer, $limit, 'api'));

        return response()->json(['data' => $matches->map(fn (array $m) => [
            'type' => 'opportunity',
            'opportunity' => OpportunityResources::opportunity($m['opportunity'], $viewer),
            'score' => $m['score'],
            'band' => $m['band'],
            'reasons' => $m['reasons'],
        ])->all()]);
    }

    public function feedback(Request $request): JsonResponse
    {
        $v = $request->validate(OpportunityInput::feedback());

        $id = $this->commands->dispatch(new RateMatch(
            raterId: (int) $request->user()->id,
            subjectType: $v['subject_type'],
            subject: (string) $v['subject'],
            useful: (bool) $v['useful'],
            reasons: $v['reasons'] ?? [],
        ));

        return response()->json(['data' => ['id' => $id, 'useful' => (bool) $v['useful']]], 201);
    }
}
