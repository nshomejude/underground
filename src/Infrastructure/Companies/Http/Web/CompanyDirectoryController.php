<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Http\Web;

use App\Services\MemberAccess;
use Application\Companies\Queries\GetListedCompany;
use Application\Companies\Queries\ListCompanyRecords;
use Application\Companies\Queries\SearchCompanies;
use Application\Companies\Support\CompanyFilters;
use Application\Companies\Support\CompanyPresenter;
use Application\Companies\Support\CompanyRecords;
use Domain\Companies\ValueObjects\CompanyStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Infrastructure\Companies\Models\Company;
use Shared\Api\CursorPaginator;
use Shared\Bus\QueryBus;

/**
 * Web twin of GET /api/v1/companies and /api/v1/companies/{company}: the members' company registry.
 * Approved members see every listed company in full. Everyone else (guests, members not yet approved)
 * sees only active companies that opted in with `public_listing`, and only their public card fields.
 */
final class CompanyDirectoryController
{
    public function __construct(
        private readonly QueryBus $queries,
        private readonly MemberAccess $access,
    ) {}

    public function index(Request $request): View
    {
        $input = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'sector' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', Rule::in(array_keys((array) config('companies.regions')))],
            'cursor' => ['nullable', 'string', 'max:500'],
        ]);
        $filters = CompanyFilters::fromArray($input);
        $member = $this->isMember($request);

        $page = $member
            ? $this->queries->ask(new SearchCompanies($filters, $input['cursor'] ?? null, 24))
            : CursorPaginator::paginate(
                (new CompanyFilters($filters->q, $filters->sector, $filters->region, CompanyStatus::Active->value))
                    ->apply(Company::query())->where('companies.public_listing', true),
                $input['cursor'] ?? null,
                24,
                'id',
                map: static fn (Company $c): array => self::card($c),
            );

        return view('companies.directory.index', [
            'page' => $page,
            'member' => $member,
            'filters' => ['q' => $input['q'] ?? '', 'sector' => $input['sector'] ?? '', 'region' => $input['region'] ?? ''],
            'regions' => (array) config('companies.regions'),
            'sectors' => DB::table('sectors')->orderBy('name')->pluck('name', 'slug')->all(),
        ]);
    }

    public function show(Request $request, string $company): View
    {
        if (! $this->isMember($request)) {
            $model = Company::query()->where('slug', $company)->where('status', CompanyStatus::Active->value)
                ->where('public_listing', true)->firstOrFail();

            return view('companies.directory.public', ['company' => self::card($model)]);
        }

        $viewer = (int) $request->user()->id;
        $model = $this->queries->ask(new GetListedCompany($company, $viewer));

        return view('companies.directory.show', [
            'company' => CompanyPresenter::public($model),
            'offerings' => $this->queries->ask(new ListCompanyRecords(CompanyRecords::OFFERING, (string) $model->id, $viewer)),
            'people' => $this->queries->ask(new ListCompanyRecords(CompanyRecords::PERSON, (string) $model->id, $viewer)),
            'branches' => $this->queries->ask(new ListCompanyRecords(CompanyRecords::BRANCH, (string) $model->id, $viewer)),
        ]);
    }

    private function isMember(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && $this->access->canUseNetwork($user);
    }

    /**
     * The guest-safe card: no registration numbers, contacts, documents or financials.
     *
     * @return array<string, mixed>
     */
    private static function card(Company $c): array
    {
        $full = CompanyPresenter::public($c);

        return array_intersect_key($full, array_flip(['slug', 'name', 'logo_url', 'region_name', 'city', 'sectors']))
            + ['member_since' => $c->created_at?->format('Y')];
    }
}
