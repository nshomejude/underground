<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PlanAdminRequest;
use App\Models\MembershipPlan;
use Application\Plans\Commands\DeletePlan;
use Application\Plans\Commands\SavePlan;
use Application\Plans\Queries\ListPlans;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Admin CRUD for membership plans. */
final class MembershipPlanAdminController extends Controller
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    public function index(): View
    {
        return view('admin.plans.index', ['plans' => $this->queries->ask(new ListPlans)]);
    }

    public function create(): View
    {
        return view('admin.plans.create', ['plan' => new MembershipPlan([
            'currency' => 'USD', 'billing_interval' => 'by_invitation', 'is_active' => true, 'position' => 0,
            'limits' => ['vote_rank' => 1, 'forum_access' => 'none', 'inquiry_response' => 'standard'],
        ])]);
    }

    public function store(PlanAdminRequest $request): RedirectResponse
    {
        $this->commands->dispatch(new SavePlan(null, $request->planAttributes()));

        return redirect()->route('admin.plans.index')->with('status', 'Plan created.');
    }

    public function edit(MembershipPlan $plan): View
    {
        return view('admin.plans.edit', ['plan' => $plan]);
    }

    public function update(PlanAdminRequest $request, MembershipPlan $plan): RedirectResponse
    {
        $this->commands->dispatch(new SavePlan($plan->id, $request->planAttributes()));

        return redirect()->route('admin.plans.index')->with('status', 'Plan updated.');
    }

    public function destroy(MembershipPlan $plan): RedirectResponse
    {
        try {
            $this->commands->dispatch(new DeletePlan($plan->id));
        } catch (RuleViolation $violation) {
            return redirect()->route('admin.plans.index')->withErrors([$violation->field() ?? 'plan' => $violation->getMessage()]);
        }

        return redirect()->route('admin.plans.index')->with('status', 'Plan deleted.');
    }
}
