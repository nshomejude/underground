<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Http\Web;

use Application\Investment\Commands\ChangeOpportunityStatus;
use Application\Investment\Commands\DecideDataRoomAccess;
use Application\Investment\Commands\SaveOpportunity;
use Application\Investment\Commands\SetDocumentStaffVisibility;
use Application\Investment\Commands\UploadOpportunityDocument;
use Application\Investment\Queries\GetOpportunity;
use Application\Investment\Queries\ListMyOpportunities;
use Application\Investment\Support\InvestmentAccess;
use Application\Investment\Support\OpportunityInput;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Infrastructure\Companies\Http\Web\DispatchesCompanyCommands;
use Infrastructure\Investment\Models\InvestmentDocument;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** /account/company/investment: the company's funding rounds, data room and access requests. */
final class AccountInvestmentController extends Controller
{
    use DispatchesCompanyCommands;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly InvestmentAccess $access,
    ) {}

    protected function bus(): CommandBus
    {
        return $this->commands;
    }

    public function index(Request $request): View
    {
        $hasCompany = $this->access->companyIdFor($request->user()->id) !== null;

        return view('investment.account.index', [
            'hasCompany' => $hasCompany,
            'rounds' => $hasCompany ? $this->queries->ask(new ListMyOpportunities($request->user()->id)) : [],
            'round' => null,
        ]);
    }

    public function edit(Request $request, int $opportunity): View
    {
        $round = $this->queries->ask(new GetOpportunity($opportunity, $request->user()->id));

        if (! $round['viewer']['can_manage'] || $round['company']['id'] !== $this->access->companyIdFor($request->user()->id)) {
            throw RuleViolation::notFound('Opportunity not found.');
        }

        return view('investment.account.edit', ['round' => $round]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = Validator::make(OpportunityForm::toInput($request), OpportunityInput::rules(creating: true))->validate();

        try {
            $id = $this->commands->dispatch(new SaveOpportunity($request->user()->id, $input));
        } catch (RuleViolation $v) {
            if ($v->status() === 422) {
                throw ValidationException::withMessages([$v->field() ?? 'company' => $v->getMessage()]);
            }
            throw $v;
        }

        return redirect()->route('account.company.investment.edit', $id)->with('status', 'Draft saved. Add documents, then publish when ready.');
    }

    public function update(Request $request, int $opportunity): RedirectResponse
    {
        $input = Validator::make(OpportunityForm::toInput($request), OpportunityInput::rules(creating: true))->validate();

        return $this->run(new SaveOpportunity($request->user()->id, $input, $opportunity), 'Round updated.');
    }

    public function publish(Request $request, int $opportunity): RedirectResponse
    {
        return $this->run(new ChangeOpportunityStatus($opportunity, $request->user()->id, 'published'), 'Round published to verified investors.');
    }

    public function close(Request $request, int $opportunity): RedirectResponse
    {
        $input = $request->validate(['reason' => ['required', Rule::in(['funded', 'withdrawn'])]]);

        return $this->run(new ChangeOpportunityStatus($opportunity, $request->user()->id, 'closed', $input['reason']), 'Round closed.');
    }

    public function upload(Request $request, int $opportunity): RedirectResponse
    {
        $input = $request->validate([
            'kind' => ['required', Rule::in(array_keys(InvestmentDocument::KINDS))],
            'file' => ['required', 'file', 'max:'.(int) config('companies.documents_max_kb', 10240)],
        ]);

        return $this->run(new UploadOpportunityDocument(
            $opportunity, $request->user()->id, $input['kind'], (string) $input['file']->getRealPath(), $input['file']->getClientOriginalName(),
            staffVisible: $request->boolean('staff_visible'),
        ), 'Document added to the data room.');
    }

    /** Owner/admin only: opens or closes one data-room document to the company's staff role. */
    public function staffVisibility(Request $request, int $document): RedirectResponse
    {
        return $this->run(new SetDocumentStaffVisibility($document, $request->user()->id, $request->boolean('staff_visible')), 'Document visibility saved.');
    }

    public function decide(Request $request, int $interest): RedirectResponse
    {
        $input = $request->validate(['grant' => ['required', 'boolean']]);

        return $this->run(new DecideDataRoomAccess($interest, $request->user()->id, $request->boolean('grant')), $input['grant'] ? 'Access granted.' : 'Request declined.');
    }
}
