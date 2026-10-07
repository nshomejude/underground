<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Http\Web;

use Application\Companies\Queries\GetListedCompany;
use Application\Companies\Queries\ListCompanyRecords;
use Application\Companies\Queries\SearchCompanies;
use Application\Companies\Support\CompanyFilters;
use Application\Companies\Support\CompanyPresenter;
use Application\Companies\Support\CompanyRecords;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Shared\Bus\QueryBus;

/** Web twin of GET /api/v1/companies and /api/v1/companies/{company}: the members' company registry. */
final class CompanyDirectoryController
{
    public function __construct(private readonly QueryBus $queries) {}

    public function index(Request $request): View
    {
        $input = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'sector' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', Rule::in(array_keys((array) config('companies.regions')))],
            'cursor' => ['nullable', 'string', 'max:500'],
        ]);

        return view('companies.directory.index', [
            'page' => $this->queries->ask(new SearchCompanies(CompanyFilters::fromArray($input), $input['cursor'] ?? null, 24)),
            'filters' => ['q' => $input['q'] ?? '', 'sector' => $input['sector'] ?? '', 'region' => $input['region'] ?? ''],
            'regions' => (array) config('companies.regions'),
            'sectors' => DB::table('sectors')->orderBy('name')->pluck('name', 'slug')->all(),
        ]);
    }

    public function show(Request $request, string $company): View
    {
        $viewer = (int) $request->user()->id;
        $model = $this->queries->ask(new GetListedCompany($company, $viewer));

        return view('companies.directory.show', [
            'company' => CompanyPresenter::public($model),
            'offerings' => $this->queries->ask(new ListCompanyRecords(CompanyRecords::OFFERING, (string) $model->id, $viewer)),
            'people' => $this->queries->ask(new ListCompanyRecords(CompanyRecords::PERSON, (string) $model->id, $viewer)),
            'branches' => $this->queries->ask(new ListCompanyRecords(CompanyRecords::BRANCH, (string) $model->id, $viewer)),
        ]);
    }
}
