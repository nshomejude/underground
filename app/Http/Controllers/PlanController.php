<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Application\Plans\PlanCatalog;
use Application\Plans\Queries\GetMySubscriptions;
use Application\Plans\Queries\GetPlanComparison;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Shared\Bus\QueryBus;

/** The plan comparison: members (with upgrade requests) and the public marketing page. */
final class PlanController extends Controller
{
    public function __construct(
        private readonly QueryBus $queries,
        private readonly PlanCatalog $catalog,
    ) {}

    public function index(Request $request): View
    {
        $comparison = $this->queries->ask(new GetPlanComparison($request->user()->id));

        return view('plans.index', [
            'plans' => $comparison->plans,
            'rank' => $comparison->rank,
            'isMember' => $comparison->isMember,
            'canRequest' => $comparison->canRequest,
            'current' => $comparison->current,
            'pending' => $comparison->pending,
            'service' => $this->catalog,
            'matrix' => $comparison->matrix,
            // Web twin of GET /api/v1/subscriptions/me.
            'subscriptions' => $this->queries->ask(new GetMySubscriptions($request->user()->id)),
        ]);
    }

    public function publicIndex(): View
    {
        $comparison = $this->queries->ask(new GetPlanComparison);

        return view('plans.public', [
            'plans' => $comparison->plans,
            'service' => $this->catalog,
            'matrix' => $comparison->matrix,
        ]);
    }
}
