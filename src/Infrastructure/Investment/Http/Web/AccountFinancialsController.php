<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Http\Web;

use Application\Investment\Commands\DeleteFinancialReport;
use Application\Investment\Commands\SaveFinancialReport;
use Application\Investment\Commands\SubmitFinancialReport;
use Application\Investment\Queries\ListMyFinancials;
use Application\Investment\Support\FinancialInput;
use Application\Investment\Support\InvestmentAccess;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Infrastructure\Companies\CompanyDocumentVault;
use Infrastructure\Companies\Http\Web\DispatchesCompanyCommands;
use Infrastructure\Investment\Models\FinancialReport;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** /account/company/financials: annual reports, corrections history and the company's own trend chart. */
final class AccountFinancialsController extends Controller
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
        $data = $this->access->companyIdFor($request->user()->id) === null ? null : $this->queries->ask(new ListMyFinancials($request->user()->id));
        $editYear = (int) $request->query('year', (string) (now()->year - 1));

        return view('investment.account.financials', [
            'data' => $data,
            'editYear' => $editYear,
            'editing' => collect($data['reports'] ?? [])->firstWhere('fiscal_year', $editYear),
            'chart' => $data === null ? null : SvgChart::line(array_map(fn ($p) => $p['value'], $data['trend']['series']), 'Revenue by fiscal year'),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $input = $request->validate(FinancialInput::rules() + [
            'fiscal_year' => ['required', 'integer', 'min:'.FinancialInput::minYear(), 'max:'.FinancialInput::maxYear()],
            'attachment' => ['sometimes', 'nullable', 'file', 'max:'.(int) config('companies.documents_max_kb', 10240)],
        ]);
        $file = $request->file('attachment');

        return $this->run(new SaveFinancialReport(
            $request->user()->id, (int) $input['fiscal_year'], FinancialInput::columns($input),
            $file?->getRealPath() ?: null, $file?->getClientOriginalName(),
        ), 'Report saved as a draft. Submit it when the figures are final.', route('account.company.financials', ['year' => $input['fiscal_year']]));
    }

    public function submit(Request $request, int $year): RedirectResponse
    {
        return $this->run(new SubmitFinancialReport($request->user()->id, $year), "Report for {$year} submitted to FECAPME.");
    }

    public function destroy(Request $request, int $year): RedirectResponse
    {
        return $this->run(new DeleteFinancialReport($request->user()->id, $year), 'Draft deleted.', route('account.company.financials'));
    }

    public function attachment(Request $request, int $year, CompanyDocumentVault $vault): StreamedResponse
    {
        $this->queries->ask(new ListMyFinancials($request->user()->id, $year)); // authorizes (404 for outsiders)

        $report = FinancialReport::query()->where('company_id', $this->access->companyIdFor($request->user()->id))->where('fiscal_year', $year)->first();
        if ($report?->attachment_path === null) {
            throw RuleViolation::notFound('No attachment.');
        }

        return $vault->disk()->download($report->attachment_path, (string) $report->attachment_name, ['Cache-Control' => 'private, no-store']);
    }
}
