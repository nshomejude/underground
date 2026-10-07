<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Http\Api;

use Application\Companies\Commands\RegisterCompany;
use Application\Companies\Commands\RemoveCompanyRecord;
use Application\Companies\Commands\SaveCompanyRecord;
use Application\Companies\Commands\UpdateCompanyProfile;
use Application\Companies\Queries\GetListedCompany;
use Application\Companies\Queries\GetMyCompany;
use Application\Companies\Queries\ListCompanyRecords;
use Application\Companies\Queries\SearchCompanies;
use Application\Companies\Support\CompanyAccess;
use Application\Companies\Support\CompanyFilters;
use Application\Companies\Support\CompanyPresenter;
use Application\Companies\Support\CompanyProfile;
use Application\Companies\Support\CompanyRecords;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** /api/v1/companies: the member company registry. Each action only builds a command or query. */
final class CompanyApiController extends Controller
{
    /** URL segment => record kind. */
    public const RECORDS = ['products' => CompanyRecords::OFFERING, 'people' => CompanyRecords::PERSON, 'branches' => CompanyRecords::BRANCH];

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly CompanyAccess $access,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sector' => ['sometimes', 'nullable', 'string', 'max:120'],
            'region' => ['sometimes', 'nullable', Rule::in(array_keys((array) config('companies.regions')))],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:500'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.(int) config('api.cursor.max_limit', 100)],
        ]);

        return response()->json($this->queries->ask(new SearchCompanies(
            CompanyFilters::fromArray($input),
            $input['cursor'] ?? null,
            isset($input['limit']) ? (int) $input['limit'] : null,
        )));
    }

    public function show(Request $request, string $company): JsonResponse
    {
        $model = $this->queries->ask(new GetListedCompany($company, $request->user()->id));

        return response()->json(['data' => CompanyPresenter::public($model)]);
    }

    public function records(Request $request, string $company, string $records): JsonResponse
    {
        return response()->json(['data' => $this->queries->ask(new ListCompanyRecords(self::RECORDS[$records], $company, $request->user()->id))]);
    }

    public function me(Request $request): JsonResponse
    {
        $details = $this->queries->ask(new GetMyCompany($request->user()->id)) ?? throw RuleViolation::notFound('You do not act for a company yet.');

        return response()->json(['data' => CompanyPresenter::private($details->company, $details->role?->value) + [
            'products' => array_map(CompanyPresenter::offering(...), $details->offerings),
            'people' => array_map(fn ($p) => CompanyPresenter::person($p, true), $details->people),
            'branches' => array_map(CompanyPresenter::branch(...), $details->branches),
            'documents' => array_map(CompanyPresenter::document(...), $details->documents),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate(CompanyProfile::rules(creating: true) + $this->sectorRules());

        $id = $this->commands->dispatch(new RegisterCompany(
            $request->user()->id,
            array_intersect_key($input, array_flip(CompanyProfile::FIELDS)),
            $input['sectors'] ?? [],
        ));

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function update(Request $request): JsonResponse
    {
        $companyId = $this->myCompanyId($request);
        $input = $request->validate(CompanyProfile::rules(creating: false) + $this->sectorRules());

        $this->commands->dispatch(new UpdateCompanyProfile(
            $companyId,
            $request->user()->id,
            array_intersect_key($input, array_flip(CompanyProfile::FIELDS)),
            array_key_exists('sectors', $input) ? (array) $input['sectors'] : null,
        ));

        return $this->me($request);
    }

    public function storeRecord(Request $request, string $records): JsonResponse
    {
        $kind = self::RECORDS[$records];
        $companyId = $this->myCompanyId($request);
        $input = $request->validate(CompanyRecords::rules($kind));

        $id = $this->commands->dispatch(new SaveCompanyRecord($kind, $companyId, $request->user()->id, $input));

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function updateRecord(Request $request, string $records, int $id): JsonResponse
    {
        $kind = self::RECORDS[$records];
        $companyId = $this->myCompanyId($request);
        $input = $request->validate(CompanyRecords::rules($kind));

        $this->commands->dispatch(new SaveCompanyRecord($kind, $companyId, $request->user()->id, $input, $id));

        return response()->json(['data' => ['id' => $id]]);
    }

    public function destroyRecord(Request $request, string $records, int $id): JsonResponse
    {
        $this->commands->dispatch(new RemoveCompanyRecord(self::RECORDS[$records], $this->myCompanyId($request), $request->user()->id, $id));

        return response()->json(null, 204);
    }

    private function myCompanyId(Request $request): int
    {
        return $this->access->companyIdFor($request->user()->id) ?? throw RuleViolation::notFound('You do not act for a company yet.');
    }

    /** @return array<string, list<mixed>> */
    private function sectorRules(): array
    {
        return ['sectors' => ['sometimes', 'array', 'max:10'], 'sectors.*' => ['string', 'max:120']];
    }
}
