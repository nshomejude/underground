<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Opportunities;

use Application\Network\Opportunities\Commands\AdvanceDealStage;
use Application\Network\Opportunities\Commands\CreateDeal;
use Application\Network\Opportunities\Queries\GetDeal;
use Application\Network\Opportunities\Queries\ListDeals;
use Application\Network\Opportunities\Queries\MyMatchmakingStats;
use Domain\Network\Opportunities\DealStage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\DealRecord;
use Infrastructure\Persistence\Eloquent\Network\Opportunities\DealStageChangeRecord;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** The deal pipeline between members, and the key owner's own matchmaking numbers. */
final class DealController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $v = $request->validate([
            'cursor' => ['nullable', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'stage' => ['nullable', Rule::in(DealStage::values())],
        ]);
        $viewer = (int) $request->user()->id;
        $page = $this->queries->ask(new ListDeals($viewer, $v['stage'] ?? null, $v['cursor'] ?? null, (int) ($v['limit'] ?? 25)));

        return response()->json([
            'data' => array_map(fn (DealRecord $d) => OpportunityResources::deal($d, $viewer), $page['data']),
            'meta' => $page['meta'],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $v = $request->validate(OpportunityInput::deal());

        $id = $this->commands->dispatch(new CreateDeal(
            ownerId: (int) $request->user()->id,
            counterpartySlug: $v['member'],
            title: $v['title'],
            valueMinor: isset($v['value_minor']) ? (int) $v['value_minor'] : null,
            currency: $v['currency'] ?? (string) config('matchmaking.default_currency', 'XAF'),
            opportunityId: isset($v['opportunity_id']) ? (int) $v['opportunity_id'] : null,
            stage: $v['stage'] ?? DealStage::Lead->value,
        ));

        return $this->show($request, (int) $id)->setStatusCode(201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $viewer = (int) $request->user()->id;
        $deal = $this->queries->ask(new GetDeal($viewer, $id));

        return response()->json(['data' => OpportunityResources::deal($deal, $viewer) + [
            'history' => $deal->changes->map(fn (DealStageChangeRecord $c) => OpportunityResources::stageChange($c))->all(),
        ]]);
    }

    public function stage(Request $request, int $id): JsonResponse
    {
        $v = $request->validate(OpportunityInput::stage());

        $this->commands->dispatch(new AdvanceDealStage(
            dealId: $id,
            actorId: (int) $request->user()->id,
            stage: $v['stage'],
            valueMinor: isset($v['value_minor']) ? (int) $v['value_minor'] : null,
            lostReason: $v['lost_reason'] ?? null,
        ));

        return $this->show($request, $id);
    }

    public function stats(Request $request): JsonResponse
    {
        $v = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return response()->json(['data' => $this->queries->ask(new MyMatchmakingStats(
            (int) $request->user()->id,
            $v['from'] ?? now()->subDays(89)->toDateString(),
            $v['to'] ?? now()->toDateString(),
        ))]);
    }
}
