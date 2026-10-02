<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReportsRuleViolations;
use App\Http\Requests\PlanChangeFormRequest;
use App\Models\PlanChangeRequest;
use Application\Plans\Commands\RequestPlanChange;
use Application\Plans\Commands\WithdrawPlanChange;
use Application\Plans\Queries\ListMyPlanChangeRequests;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** A member's plan change requests: send, list and withdraw. */
final class PlanRequestController extends Controller
{
    use ReportsRuleViolations;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function store(PlanChangeFormRequest $request): RedirectResponse
    {
        try {
            $this->commands->dispatch(new RequestPlanChange(
                userId: $request->user()->id,
                planId: $request->integer('plan_id'),
                note: $request->validated('note'),
                amountCents: $request->filled('amount') ? (int) round(((float) $request->input('amount')) * 100) : null,
            ));
        } catch (RuleViolation $violation) {
            throw $this->asValidationError($violation);
        }

        return redirect()->route('plans.requests')->with('status', 'Your request was sent. We have emailed you a receipt.');
    }

    public function index(Request $request): View
    {
        $page = $this->queries->ask(new ListMyPlanChangeRequests($request->user()->id, limit: 100));

        return view('plans.requests', ['requests' => collect($page['data'])]);
    }

    public function withdraw(Request $request, PlanChangeRequest $planChangeRequest): RedirectResponse
    {
        $this->commands->dispatch(new WithdrawPlanChange($request->user()->id, $planChangeRequest->id));

        return redirect()->route('plans.requests')->with('status', 'Your request was withdrawn.');
    }
}
