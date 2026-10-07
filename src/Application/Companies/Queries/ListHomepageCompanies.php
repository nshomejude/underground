<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Domain\Companies\ValueObjects\CompanyStatus;
use Illuminate\Support\Facades\DB;
use Infrastructure\Companies\Models\Company;

/**
 * Public homepage directory teaser: the most recent listed (active) member companies, public
 * fields only (verified ones first), plus the sector and region lists for the search filters.
 */
final class ListHomepageCompanies
{
    /**
     * @return array{companies: list<array{name: string, slug: string, logo_url: ?string, sector: ?string, region: ?string, city: ?string, member_since: ?int, verified: bool}>, sectors: array<string, string>, regions: array<string, string>}
     */
    public function __invoke(int $limit = 6): array
    {
        $companies = Company::query()
            ->where('status', CompanyStatus::Active->value)
            ->orderByRaw('case when source_verification_id is null then 1 else 0 end')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $primary = DB::table('company_sector')
            ->join('sectors', 'sectors.id', '=', 'company_sector.sector_id')
            ->whereIn('company_sector.company_id', $companies->pluck('id')->all())
            ->orderByDesc('company_sector.is_primary')->orderBy('sectors.name')
            ->get(['company_sector.company_id', 'sectors.name'])
            ->groupBy('company_id')
            ->map(fn ($rows): string => (string) $rows->first()->name);

        return [
            'companies' => $companies->map(fn (Company $c): array => [
                'name' => $c->displayName(),
                'slug' => (string) $c->slug,
                'logo_url' => $c->logoUrl(),
                'sector' => $primary[$c->id] ?? null,
                'region' => $c->regionName(),
                'city' => $c->city,
                'member_since' => $c->created_at?->year,
                'verified' => $c->source_verification_id !== null,
            ])->values()->all(),
            'sectors' => DB::table('sectors')->orderBy('name')->pluck('name', 'slug')->map(fn ($n): string => (string) $n)->all(),
            'regions' => (array) config('companies.regions', []),
        ];
    }
}
