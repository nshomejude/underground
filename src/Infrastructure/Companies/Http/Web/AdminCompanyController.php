<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Http\Web;

use Application\Companies\Commands\ChangeCompanyStatus;
use Application\Companies\Commands\ReviewCompanyDocument;
use Application\Companies\Commands\UpdateCompanyProfile;
use Application\Companies\Queries\AdminListCompanies;
use Application\Companies\Queries\ExportCompanies;
use Application\Companies\Queries\GetCompanyAsManager;
use Application\Companies\Support\CompanyFilters;
use Application\Companies\Support\CompanyPresenter;
use Application\Companies\Support\CompanyProfile;
use Application\Companies\Support\CompanySectors;
use Domain\Companies\ValueObjects\CompanyStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Infrastructure\Companies\Models\CompanyDocument;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** /admin/companies: the registry CRM for staff admins. */
final class AdminCompanyController extends Controller
{
    use DispatchesCompanyCommands;
    use ServesCompanyDocuments;

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly CompanySectors $sectors,
    ) {}

    protected function bus(): CommandBus
    {
        return $this->commands;
    }

    public function index(Request $request): View
    {
        $filters = CompanyFilters::fromArray($request->query());

        return view('companies.admin.index', [
            'companies' => $this->queries->ask(new AdminListCompanies($request->user()->id, $filters)),
            'filters' => $filters,
            'sectorOptions' => $this->sectors->options(),
            'tierOptions' => DB::table('membership_tiers')->orderBy('id')->pluck('name', 'slug')->all(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->queries->ask(new ExportCompanies($request->user()->id, CompanyFilters::fromArray($request->query())));

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so spreadsheets read accents correctly
            foreach ($rows as $row) {
                fputcsv($out, $row, escape: '');
            }
            fclose($out);
        }, 'companies-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public function show(Request $request, int $company): View
    {
        $details = $this->queries->ask(new GetCompanyAsManager($company, $request->user()->id));

        return view('companies.admin.show', [
            'details' => $details,
            'plan' => CompanyPresenter::plan($details->company),
            'sectorOptions' => $this->sectors->options(),
            'selectedSectors' => $this->sectors->slugsOf($details->company->id),
            'statuses' => CompanyStatus::values(),
        ]);
    }

    public function update(Request $request, int $company): RedirectResponse
    {
        $input = $request->validate(CompanyProfile::rules(creating: false) + [
            'sectors' => ['sometimes', 'array', 'max:10'], 'sectors.*' => ['string', 'max:120'],
        ]);
        $changes = array_intersect_key($input, array_flip(CompanyProfile::FIELDS));
        if (($changes['tax_id'] ?? null) === null) {
            unset($changes['tax_id']);
        }

        return $this->run(new UpdateCompanyProfile($company, $request->user()->id, $changes, array_values($input['sectors'] ?? [])), 'Company saved.');
    }

    public function status(Request $request, int $company): RedirectResponse
    {
        $input = $request->validate(['status' => ['required', 'in:'.implode(',', CompanyStatus::values())]]);

        return $this->run(new ChangeCompanyStatus($company, $request->user()->id, $input['status']), 'Status changed.');
    }

    public function reviewDocument(Request $request, int $document): RedirectResponse
    {
        $input = $request->validate(['decision' => ['required', 'in:accept,reject'], 'note' => ['nullable', 'string', 'max:2000']]);

        return $this->run(new ReviewCompanyDocument($document, $request->user()->id, $input['decision'] === 'accept', $input['note'] ?? null), 'Document reviewed.');
    }

    public function downloadDocument(int $document): StreamedResponse
    {
        $companyId = (int) CompanyDocument::query()->whereKey($document)->value('company_id');

        return $this->streamDocument($companyId, $document);
    }
}
