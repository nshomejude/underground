<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Opportunities;

use Application\Network\Opportunities\Commands\ChangeOpportunityStatus;
use Application\Network\Opportunities\Commands\CreateOpportunity;
use Application\Network\Opportunities\Commands\DecideOpportunityResponse;
use Application\Network\Opportunities\Commands\RespondToOpportunity;
use Application\Network\Opportunities\Commands\UpdateOpportunity;
use Application\Network\Opportunities\Queries\GetOpportunity;
use Application\Network\Opportunities\Queries\GetOpportunityMatches;
use Application\Network\Opportunities\Queries\ListOpportunities;
use Application\Network\Opportunities\Queries\ListOpportunityResponses;
use Application\Network\Support\ProfilePresenter;
use Domain\Network\Opportunities\OpportunityType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityRecord;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\OpportunityResponseRecord;
use Interfaces\Http\Api\V1\Network\Resources;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** B2B opportunities: post, browse, edit, close, match to companies, and express interest. */
final class OpportunityController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly ProfilePresenter $presenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $v = $request->validate([
            'cursor' => ['nullable', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'mine' => ['nullable', 'boolean'],
            'type' => ['nullable', Rule::in(OpportunityType::values())],
            'status' => ['nullable', Rule::in(['open', 'closed', 'withdrawn'])],
            'sector' => ['nullable', 'array', 'max:14'],
            'sector.*' => ['string', Rule::in(array_keys((array) config('network.sectors')))],
            'region' => ['nullable', 'string', 'max:80'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $viewer = (int) $request->user()->id;

        $page = $this->queries->ask(new ListOpportunities(
            $viewer,
            array_intersect_key($v, array_flip(['mine', 'type', 'status', 'sector', 'region', 'q'])),
            $v['cursor'] ?? null,
            (int) ($v['limit'] ?? 25),
        ));

        return response()->json([
            'data' => array_map(fn (OpportunityRecord $o) => OpportunityResources::opportunity($o, $viewer), $page['data']),
            'meta' => $page['meta'],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $v = $request->validate(OpportunityInput::opportunity());

        $id = $this->commands->dispatch(new CreateOpportunity(
            memberId: (int) $request->user()->id,
            type: $v['type'],
            title: $v['title'],
            description: $v['description'],
            sectors: $v['sectors'],
            wantedRoles: $v['wanted_roles'] ?? [],
            region: $v['region'] ?? null,
            valueMinMinor: isset($v['value_min_minor']) ? (int) $v['value_min_minor'] : null,
            valueMaxMinor: isset($v['value_max_minor']) ? (int) $v['value_max_minor'] : null,
            currency: $v['currency'] ?? (string) config('matchmaking.default_currency', 'XAF'),
            deadline: $v['deadline'] ?? null,
            visibility: $v['visibility'] ?? 'members',
        ));

        return $this->show($request, (int) $id)->setStatusCode(201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $viewer = (int) $request->user()->id;
        $page = $this->queries->ask(new GetOpportunity($viewer, $id));

        return response()->json(['data' => OpportunityResources::opportunity($page['opportunity'], $viewer) + [
            'match' => $page['match'],
            'my_response' => $page['my_response'] ? [
                'id' => $page['my_response']->id,
                'status' => $page['my_response']->status,
                'created_at' => $page['my_response']->created_at?->toIso8601String(),
            ] : null,
            'response_counts' => $page['response_counts'],
        ]]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(OpportunityInput::opportunity(partial: true));
        $this->commands->dispatch(new UpdateOpportunity($id, (int) $request->user()->id, $v));

        return $this->show($request, $id);
    }

    public function close(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['status' => ['required', Rule::in(['closed', 'withdrawn'])]]);
        $this->commands->dispatch(new ChangeOpportunityStatus($id, (int) $request->user()->id, $v['status']));

        return $this->show($request, $id);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->commands->dispatch(new ChangeOpportunityStatus($id, (int) $request->user()->id, 'withdrawn'));

        return response()->json(null, 204);
    }

    /** Companies that fit the key owner's opportunity, with why each one matched. */
    public function matches(Request $request, int $id): JsonResponse
    {
        $limit = max(1, min(50, (int) $request->query('limit', 20)));
        $matches = $this->queries->ask(new GetOpportunityMatches((int) $request->user()->id, $id, $limit, 'api'));

        return response()->json(['data' => $matches->map(fn (array $m) => [
            'member' => Resources::member($this->presenter->publicPayload($m['profile'])),
            'score' => $m['score'],
            'band' => $m['band'],
            'reasons' => $m['reasons'],
        ])->all()]);
    }

    public function respond(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(OpportunityInput::respond());
        $responseId = $this->commands->dispatch(new RespondToOpportunity($id, (int) $request->user()->id, $v['message']));

        return response()->json(['data' => ['id' => $responseId, 'opportunity_id' => $id, 'status' => 'pending']], 201);
    }

    public function responses(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(['cursor' => ['nullable', 'string', 'max:200'], 'limit' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $page = $this->queries->ask(new ListOpportunityResponses((int) $request->user()->id, $id, $v['cursor'] ?? null, (int) ($v['limit'] ?? 25)));

        return response()->json([
            'data' => array_map(fn (OpportunityResponseRecord $r) => OpportunityResources::response($r), $page['data']),
            'meta' => $page['meta'],
        ]);
    }

    public function decide(Request $request, int $id, int $responseId): JsonResponse
    {
        $v = $request->validate(['action' => ['required', 'in:accept,decline']]);
        $accept = $v['action'] === 'accept';
        $dealId = $this->commands->dispatch(new DecideOpportunityResponse($id, $responseId, (int) $request->user()->id, $accept));

        return response()->json(['data' => ['id' => $responseId, 'status' => $accept ? 'accepted' : 'declined', 'deal_id' => $dealId]]);
    }
}
