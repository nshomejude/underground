<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlanDecisionRequest;
use App\Models\PlanChangeRequest;
use Application\Plans\Commands\DecidePlanChange;
use Application\Plans\Queries\GetPlanChangeRequest;
use Application\Plans\Queries\ListPlanChangeRequests;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/**
 * Staff review of plan change requests. Approving records the decision,
 * upgrades the member automatically and emails them (the email goes out from
 * the plans.plan_change.decided.v1 listener).
 */
final class PlanRequestAdminController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(Request $request): View
    {
        $status = $request->query('status', 'pending');

        return view('admin.plan-requests.index', [
            'requests' => $this->queries->ask(new ListPlanChangeRequests(is_string($status) ? $status : 'pending')),
            'status' => $status,
        ]);
    }

    public function show(PlanChangeRequest $planChangeRequest): View
    {
        return view('admin.plan-requests.show', ['planRequest' => $this->queries->ask(new GetPlanChangeRequest($planChangeRequest->id))]);
    }

    public function approve(PlanDecisionRequest $request, PlanChangeRequest $planChangeRequest): RedirectResponse
    {
        return $this->decide($request, $planChangeRequest, true);
    }

    public function decline(PlanDecisionRequest $request, PlanChangeRequest $planChangeRequest): RedirectResponse
    {
        return $this->decide($request, $planChangeRequest, false);
    }

    private function decide(PlanDecisionRequest $request, PlanChangeRequest $planChangeRequest, bool $approve): RedirectResponse
    {
        try {
            $this->commands->dispatch(new DecidePlanChange(
                requestId: $planChangeRequest->id,
                reviewerId: $request->user()->id,
                approve: $approve,
                responseNote: $request->validated('response_note'),
            ));
        } catch (RuleViolation $violation) {
            return redirect()->route('admin.plan-requests.show', $planChangeRequest)
                ->withErrors([$violation->field() ?? 'response_note' => $violation->getMessage()]);
        }

        return redirect()->route('admin.plan-requests.show', $planChangeRequest)
            ->with('status', $approve ? 'Request approved: the member was upgraded automatically and emailed.' : 'Request declined and the member was emailed.');
    }
}
