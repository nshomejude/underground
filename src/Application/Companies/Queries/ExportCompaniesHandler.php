<?php

declare(strict_types=1);

namespace Application\Companies\Queries;

use Application\Companies\Support\CompanyAccess;
use Generator;
use Illuminate\Support\Facades\DB;
use Infrastructure\Companies\Models\Company;

final class ExportCompaniesHandler
{
    public const HEADER = [
        'id', 'slug', 'legal_name', 'trade_name', 'registration_number', 'tax_id_last4', 'legal_form', 'size_band',
        'employees_count', 'founded_year', 'region', 'city', 'website', 'phone', 'email', 'status', 'sectors', 'created_at',
    ];

    public function __construct(private readonly CompanyAccess $access) {}

    /** @return Generator<int, list<string|int|null>> the header row, then one row per company */
    public function __invoke(ExportCompanies $query): Generator
    {
        $this->access->adminOnly($query->actorId);

        return $this->rows($query);
    }

    private function rows(ExportCompanies $query): Generator
    {
        yield self::HEADER;

        $companies = $query->filters->apply(Company::query());

        foreach ($companies->lazyById(500, 'companies.id', 'id') as $c) {
            $sectors = DB::table('company_sector')->join('sectors', 'sectors.id', '=', 'company_sector.sector_id')
                ->where('company_sector.company_id', $c->id)->orderBy('sectors.slug')->pluck('sectors.slug')->implode('|');

            yield array_map(self::safe(...), [
                $c->id, $c->slug, $c->legal_name, $c->trade_name, $c->registration_number, $c->tax_id_last4, $c->legal_form, $c->size_band,
                $c->employees_count, $c->founded_year, $c->region, $c->city, $c->website, $c->phone, $c->email, $c->status, $sectors,
                $c->created_at?->toIso8601String(),
            ]);
        }
    }

    /** Neutralises spreadsheet formula injection (=, +, -, @ at the start of a text cell). */
    private static function safe(mixed $value): string|int|null
    {
        if (! is_string($value)) {
            return $value === null ? null : (int) $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
