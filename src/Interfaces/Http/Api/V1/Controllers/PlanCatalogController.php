<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Controllers;

use App\Models\MembershipPlan;
use Application\Plans\Queries\GetPlanComparison;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Interfaces\Http\Api\V1\Network\Resources;
use Shared\Bus\QueryBus;

/** The membership plans, and where the key owner stands among them. */
final class PlanCatalogController extends Controller
{
    public function __construct(private readonly QueryBus $queries) {}

    public function index(Request $request): JsonResponse
    {
        $comparison = $this->queries->ask(new GetPlanComparison($request->user()->id));

        return response()->json([
            'data' => $comparison->plans->map(fn (MembershipPlan $p) => Resources::plan($p))->all(),
            'meta' => [
                'rank' => $comparison->rank,
                'current_plan_id' => $comparison->current?->id,
                'can_request_change' => $comparison->canRequest,
                'pending_request' => $comparison->pending ? Resources::planRequest($comparison->pending) : null,
            ],
        ]);
    }
}
