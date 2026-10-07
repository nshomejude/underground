<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Http\Api;

use Application\Investment\Support\OpportunityInput;
use Domain\Investment\ValueObjects\Instrument;
use Shared\Api\OpenApi\Operation;

/** OpenAPI operations and schemas contributed by the Investment endpoints. */
final class InvestmentOpenApi
{
    /** @return array<string, mixed> */
    public static function opportunitySchema(): array
    {
        $int = ['type' => 'integer'];
        $nint = ['type' => ['integer', 'null']];
        $str = ['type' => 'string'];
        $nstr = ['type' => ['string', 'null']];

        return [
            'type' => 'object',
            'properties' => [
                'id' => $int, 'title' => $str, 'summary' => $nstr,
                'status' => ['type' => 'string', 'enum' => ['draft', 'published', 'closed']],
                'close_reason' => ['type' => ['string', 'null'], 'enum' => ['funded', 'withdrawn', null]],
                'instrument' => ['type' => 'string', 'enum' => Instrument::values()],
                'stage' => ['type' => ['string', 'null'], 'enum' => [...array_keys(OpportunityInput::STAGES), null]],
                'amount_sought_minor' => $int, 'min_ticket_minor' => $nint, 'currency' => $str,
                'deadline' => ['type' => ['string', 'null'], 'format' => 'date'],
                'company' => ['type' => 'object', 'properties' => ['id' => $int, 'slug' => $str, 'name' => $str, 'region' => $nstr, 'size_band' => $nstr, 'sectors' => ['type' => 'array', 'items' => $str]]],
                'use_of_funds' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['label' => $str, 'amount_minor' => $int]]],
                'traction' => ['type' => 'object', 'description' => 'revenue_band, employees, customers, milestones[{title,date}], certifications[], awards[], past_funding[{source,amount_minor,date}]'],
                'team' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['name' => $str, 'role' => $str]]],
                'assets' => $nstr,
                'share_financials' => ['type' => 'boolean', 'description' => 'When true, submitted annual revenue/profit/employees are shown to viewers'],
                'documents' => ['description' => 'Data-room documents (list) when access is granted; otherwise {count, access}'],
                'financials' => ['type' => ['array', 'null']],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function reportSchema(): array
    {
        $nint = ['type' => ['integer', 'null']];

        return [
            'type' => 'object',
            'properties' => [
                'fiscal_year' => ['type' => 'integer'], 'currency' => ['type' => 'string'],
                'status' => ['type' => 'string', 'enum' => ['draft', 'submitted', 'acknowledged', 'queried']],
                'revision' => ['type' => 'integer'],
                'revenue_minor' => $nint, 'cost_of_sales_minor' => $nint, 'operating_expenses_minor' => $nint,
                'net_profit_minor' => $nint, 'employees' => $nint, 'exports_minor' => $nint, 'investment_minor' => $nint,
                'review_note' => ['type' => ['string', 'null']],
                'revisions' => ['type' => 'array', 'items' => ['type' => 'object']],
            ],
        ];
    }

    /** @return list<Operation> */
    public static function all(): array
    {
        $tags = ['Investment'];
        $fin = ['Financials'];
        $id = ['name' => 'opportunity', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']];
        $year = ['name' => 'year', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']];
        $one = ['description' => 'OK', 'schema' => ['type' => 'object', 'properties' => ['data' => ['$ref' => '#/components/schemas/InvestmentOpportunity']]]];
        $report = ['description' => 'OK', 'schema' => ['type' => 'object', 'properties' => ['data' => ['$ref' => '#/components/schemas/FinancialReport']]]];
        $write = self::opportunitySchema();

        return [
            new Operation('GET', '/investment-opportunities', 'listInvestmentOpportunities', 'Search published funding rounds (verified investors, member companies, staff)', $tags, 'investment:read', paginated: true, parameters: [
                ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']],
                ['name' => 'instrument', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => Instrument::values()]],
                ['name' => 'stage', 'in' => 'query', 'schema' => ['type' => 'string']],
                ['name' => 'sector', 'in' => 'query', 'schema' => ['type' => 'string']],
                ['name' => 'region', 'in' => 'query', 'schema' => ['type' => 'string']],
                ['name' => 'min_amount', 'in' => 'query', 'schema' => ['type' => 'integer']],
                ['name' => 'max_amount', 'in' => 'query', 'schema' => ['type' => 'integer']],
                ['name' => 'following', 'in' => 'query', 'schema' => ['type' => 'boolean']],
            ]),
            new Operation('GET', '/investment-opportunities/mine', 'listMyInvestmentOpportunities', 'All rounds of your company, any status', $tags, 'investment:read'),
            new Operation('GET', '/investment-opportunities/{opportunity}', 'getInvestmentOpportunity', 'One round; data room and interests only when allowed', $tags, 'investment:read', parameters: [$id], responses: [200 => $one]),
            new Operation('POST', '/investment-opportunities', 'createInvestmentOpportunity', 'Create a draft round for your company (owner/admin)', $tags, 'investment:write', requestSchema: $write + ['required' => ['title', 'amount_sought_minor', 'instrument']], responses: [201 => $one]),
            new Operation('PATCH', '/investment-opportunities/{opportunity}', 'updateInvestmentOpportunity', 'Change a draft or published round', $tags, 'investment:write', parameters: [$id], requestSchema: $write, responses: [200 => $one]),
            new Operation('POST', '/investment-opportunities/{opportunity}/publish', 'publishInvestmentOpportunity', 'Publish a draft (emits investment.opportunity.published.v1)', $tags, 'investment:write', parameters: [$id]),
            new Operation('POST', '/investment-opportunities/{opportunity}/close', 'closeInvestmentOpportunity', 'Close a round as funded or withdrawn', $tags, 'investment:write', parameters: [$id], requestSchema: ['type' => 'object', 'required' => ['reason'], 'properties' => ['reason' => ['type' => 'string', 'enum' => ['funded', 'withdrawn']]]]),
            new Operation('PUT', '/investment-opportunities/{opportunity}/follow', 'followInvestmentOpportunity', 'Follow a round', $tags, 'investment:write', parameters: [$id], responses: [204 => ['description' => 'Followed']]),
            new Operation('DELETE', '/investment-opportunities/{opportunity}/follow', 'unfollowInvestmentOpportunity', 'Stop following a round', $tags, 'investment:write', parameters: [$id], responses: [204 => ['description' => 'Unfollowed']]),
            new Operation('GET', '/investment-opportunities/{opportunity}/interests', 'listInvestmentInterests', 'Interests in a round (the company sees all; an investor only their own)', $tags, 'investment:read', parameters: [$id]),
            new Operation('GET', '/investment-interests/mine', 'listMyInvestmentInterests', 'Your interests as an investor', $tags, 'investment:read'),
            new Operation('POST', '/investment-opportunities/{opportunity}/interests', 'expressInvestmentInterest', 'Express interest and optionally request the data room (verified investors; emits investment.interest.expressed.v1)', $tags, 'investment:write', parameters: [$id],
                requestSchema: ['type' => 'object', 'properties' => ['request_documents' => ['type' => 'boolean'], 'ticket_minor' => ['type' => 'integer'], 'message' => ['type' => 'string']]], responses: [201 => ['description' => 'Created']]),
            new Operation('POST', '/investment-opportunities/{opportunity}/interests/{interest}/decision', 'decideInvestmentAccess', 'Grant or decline data-room access (company; emits investment.access.granted.v1)', $tags, 'investment:write',
                parameters: [$id, ['name' => 'interest', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], requestSchema: ['type' => 'object', 'required' => ['grant'], 'properties' => ['grant' => ['type' => 'boolean']]]),
            new Operation('GET', '/investment-opportunities/{opportunity}/documents/{document}', 'downloadInvestmentDocument', 'Download a data-room document (access is logged)', $tags, 'investment:read',
                parameters: [$id, ['name' => 'document', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], responses: [200 => ['description' => 'The file']]),

            new Operation('GET', '/companies/me/financials', 'listMyFinancialReports', 'Your company annual reports with revisions and revenue trend (YoY, CAGR)', $fin, 'financials:read'),
            new Operation('GET', '/companies/me/financials/{year}', 'getMyFinancialReport', 'One fiscal year', $fin, 'financials:read', parameters: [$year], responses: [200 => $report]),
            new Operation('PUT', '/companies/me/financials/{year}', 'saveMyFinancialReport', 'Create or change a fiscal year (a submitted report is corrected as a new revision). Attachments: send multipart with POST and _method=PUT', $fin, 'financials:write',
                parameters: [$year], requestSchema: self::reportSchema(), responses: [200 => $report]),
            new Operation('DELETE', '/companies/me/financials/{year}', 'deleteMyFinancialReport', 'Delete a never-submitted draft', $fin, 'financials:write', parameters: [$year], responses: [204 => ['description' => 'Deleted']]),
            new Operation('POST', '/companies/me/financials/{year}/submit', 'submitMyFinancialReport', 'Submit a draft (emits companies.financials.submitted.v1)', $fin, 'financials:write', parameters: [$year], responses: [200 => $report]),
            new Operation('GET', '/analytics/company-growth', 'getCompanyGrowth', 'Growth aggregates by sector/region/size band (staff and approved partners; buckets under 5 companies suppressed for partners). group_by=company is staff only', $fin, 'financials:read', parameters: [
                ['name' => 'group_by', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['sector', 'region', 'size_band', 'company']]],
                ['name' => 'year', 'in' => 'query', 'schema' => ['type' => 'integer']],
                ['name' => 'suppress', 'in' => 'query', 'schema' => ['type' => 'boolean'], 'description' => 'Staff only: false returns small buckets too'],
            ]),
        ];
    }
}
