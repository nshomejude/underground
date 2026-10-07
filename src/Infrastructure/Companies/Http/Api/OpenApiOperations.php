<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Http\Api;

use Shared\Api\OpenApi\Operation;

/** The OpenAPI operations contributed by the Companies endpoints. */
final class OpenApiOperations
{
    /** @return list<Operation> */
    public static function all(): array
    {
        $str = ['type' => 'string'];
        $nstr = ['type' => ['string', 'null']];
        $int = ['type' => 'integer'];
        $bool = ['type' => 'boolean'];
        $tags = ['Companies'];

        $profile = [
            'type' => 'object',
            'properties' => [
                'legal_name' => $str, 'trade_name' => $nstr, 'registration_number' => $nstr,
                'tax_id' => ['type' => ['string', 'null'], 'description' => 'NIU; stored encrypted, only the last 4 are ever returned'],
                'legal_form' => ['type' => ['string', 'null'], 'enum' => [...array_keys((array) config('companies.legal_forms')), null]],
                'size_band' => ['type' => ['string', 'null'], 'enum' => [...array_keys((array) config('companies.size_bands')), null]],
                'employees_count' => ['type' => ['integer', 'null']], 'founded_year' => ['type' => ['integer', 'null']],
                'region' => ['type' => ['string', 'null'], 'enum' => [...array_keys((array) config('companies.regions')), null]],
                'city' => $nstr, 'address' => $nstr, 'website' => $nstr, 'phone' => $nstr, 'email' => $nstr, 'description' => $nstr,
                'sectors' => ['type' => 'array', 'items' => $str, 'description' => 'Sector slugs; the first is primary'],
            ],
        ];
        $company = ['$ref' => '#/components/schemas/Company'];

        $record = [
            'type' => 'object',
            'description' => 'products: kind, name, description, category, hs_code, unit, price_from_minor, currency, is_export, is_published, position. '
                .'people: full_name, role (ceo|director|finance|delegate|contact), title, email, phone, is_public, position. '
                .'branches: name, region, city, address, phone, is_headquarters.',
            'properties' => [
                'kind' => ['type' => 'string', 'enum' => ['product', 'service']], 'name' => $str, 'full_name' => $str, 'role' => $str,
                'price_from_minor' => $int, 'currency' => $str, 'is_public' => $bool, 'is_published' => $bool, 'is_headquarters' => $bool,
            ],
        ];
        $created = [201 => ['description' => 'Created']];

        return [
            new Operation('GET', '/companies', 'listCompanies', 'Search active member companies', $tags, 'companies:read', paginated: true, parameters: [
                ['name' => 'q', 'in' => 'query', 'schema' => $str, 'description' => 'Name or RCCM contains'],
                ['name' => 'sector', 'in' => 'query', 'schema' => $str, 'description' => 'Sector slug'],
                ['name' => 'region', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => array_keys((array) config('companies.regions'))]],
            ], responses: [200 => ['description' => 'OK', 'schema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => $company]]]]]),
            new Operation('GET', '/companies/me', 'getMyCompany', 'The company the key owner acts for, with private fields', $tags, 'companies:read'),
            new Operation('GET', '/companies/{company}', 'getCompany', 'One company by id or slug', $tags, 'companies:read', responses: [200 => ['description' => 'OK', 'schema' => ['type' => 'object', 'properties' => ['data' => $company]]]]),
            new Operation('GET', '/companies/{company}/{records}', 'listCompanyRecords', 'Published products, public people (name, role, title) or branches of a company', $tags, 'companies:read'),
            new Operation('POST', '/companies', 'registerCompany', 'Register the company the key owner acts for (becomes owner)', $tags, 'companies:write', requestSchema: $profile + ['required' => ['legal_name']], responses: $created),
            new Operation('PATCH', '/companies/me', 'updateMyCompany', 'Change any subset of the profile fields (owner/admin)', $tags, 'companies:write', requestSchema: $profile),
            new Operation('POST', '/companies/me/{records}', 'addCompanyRecord', 'Add a product/service, key person or branch', $tags, 'companies:write', requestSchema: $record, responses: $created),
            new Operation('PATCH', '/companies/me/{records}/{id}', 'replaceCompanyRecord', 'Replace a product/service, key person or branch', $tags, 'companies:write', requestSchema: $record),
            new Operation('DELETE', '/companies/me/{records}/{id}', 'removeCompanyRecord', 'Remove a product/service, key person or branch', $tags, 'companies:write', responses: [204 => ['description' => 'Removed']]),
        ];
    }

    /** @return array<string, mixed> */
    public static function companySchema(): array
    {
        $nstr = ['type' => ['string', 'null']];

        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'], 'slug' => ['type' => 'string'], 'legal_name' => ['type' => 'string'], 'trade_name' => $nstr,
                'name' => ['type' => 'string'], 'registration_number' => $nstr, 'legal_form' => $nstr, 'size_band' => $nstr,
                'employees_count' => ['type' => ['integer', 'null']], 'founded_year' => ['type' => ['integer', 'null']],
                'region' => $nstr, 'region_name' => $nstr, 'city' => $nstr, 'website' => $nstr, 'logo_url' => $nstr, 'description' => $nstr,
                'status' => ['type' => 'string', 'enum' => ['prospect', 'active', 'suspended', 'lapsed', 'exited']],
                'sectors' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string'], 'name' => ['type' => 'string'], 'is_primary' => ['type' => 'boolean']]]],
            ],
        ];
    }
}
