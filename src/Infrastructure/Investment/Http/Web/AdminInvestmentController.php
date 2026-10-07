<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Http\Web;

use Application\Investment\Commands\ModerateOpportunity;
use Application\Investment\Commands\ReviewInvestor;
use Application\Investment\Queries\AdminInvestmentOverview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Infrastructure\Companies\Http\Web\DispatchesCompanyCommands;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** /admin/investments: round moderation, investor approvals, data-room activity. */
final class AdminInvestmentController extends Controller
{
    use DispatchesCompanyCommands;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {}

    protected function bus(): CommandBus
    {
        return $this->commands;
    }

    public function index(Request $request): View
    {
        $input = $request->validate(['investors' => ['sometimes', 'nullable', Rule::in(['pending', 'approved', 'rejected'])]]);

        return view('investment.admin.index', $this->queries->ask(new AdminInvestmentOverview($request->user()->id, $input['investors'] ?? null)) + ['investorStatus' => $input['investors'] ?? null]);
    }

    public function moderate(Request $request, int $opportunity): RedirectResponse
    {
        $input = $request->validate(['hidden' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:1000']]);

        return $this->run(new ModerateOpportunity($opportunity, $request->user()->id, $request->boolean('hidden'), $input['note'] ?? null), 'Moderation saved.');
    }

    public function reviewInvestor(Request $request, int $user): RedirectResponse
    {
        $input = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:1000']]);

        return $this->run(new ReviewInvestor($user, $request->user()->id, $request->boolean('approve'), $input['note'] ?? null), 'Investor review saved.');
    }
}
