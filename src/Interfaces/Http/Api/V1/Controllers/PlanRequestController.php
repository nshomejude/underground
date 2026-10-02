<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Controllers;

use App\Http\Controllers\Concerns\ReportsRuleViolations;
use App\Models\PlanChangeRequest;
use Application\Plans\Commands\RequestPlanChange;
use Application\Plans\Commands\WithdrawPlanChange;
use Application\Plans\Queries\ListMyPlanChangeRequests;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Interfaces\Http\Api\V1\Network\Resources;
use Interfaces\Http\Api\V1\Requests\PageRequest;
use Interfaces\Http\Api\V1\Requests\StorePlanChangeRequest;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** The key owner's requests to move to another plan. */
final class PlanRequestController extends Controller
{
    use ReportsRuleViolations;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(PageRequest $request): JsonResponse
    {
        $page = $this->queries->ask(new ListMyPlanChangeRequests($request->user()->id, $request->cursorValue(), $request->limitValue()));

        return response()->json([
            'data' => $page['items']->map(fn (PlanChangeRequest $r) => Resources::planRequest($r))->all(),
            'meta' => ['next_cursor' => $page['next_cursor']],
        ]);
    }

    public function store(StorePlanChangeRequest $request): JsonResponse
    {
        try {
            $id = $this->commands->dispatch(new RequestPlanChange(
                userId: $request->user()->id,
                planId: $request->integer('plan_id'),
                note: $request->validated('note'),
                amountCents: $request->filled('amount') ? (int) round(((float) $request->input('amount')) * 100) : null,
            ));
        } catch (RuleViolation $violation) {
            throw $this->asValidationError($violation);
        }

        return response()->json(['data' => ['id' => $id, 'status' => 'pending']], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->commands->dispatch(new WithdrawPlanChange($request->user()->id, $id));

        return response()->json(null, 204);
    }
}
