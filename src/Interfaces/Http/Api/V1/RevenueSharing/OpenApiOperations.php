<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\RevenueSharing;

use Shared\Api\OpenApi\Operation;

/** OpenAPI operations for /api/v1/revenue-share/*. */
final class OpenApiOperations
{
    /** @return list<Operation> */
    public static function all(): array
    {
        $tags = ['Revenue sharing'];
        $read = 'revenue_share:read';
        $q = static fn (string $name, string $type = 'string', ?string $format = null, ?array $enum = null): array => [
            'name' => $name, 'in' => 'query', 'required' => false,
            'schema' => array_filter(['type' => $type, 'format' => $format, 'enum' => $enum]),
        ];
        $period = [$q('from', 'string', 'date'), $q('to', 'string', 'date')];

        return [
            new Operation('GET', '/revenue-share/summary', 'getRevenueShareSummary',
                'Period totals: collected, FECAPME and operator shares, settled, outstanding; breakdown by purpose and channel', $tags, $read, $period),
            new Operation('GET', '/revenue-share/allocations', 'listRevenueAllocations', 'Allocation ledger (finance only)', $tags, $read, [
                ...$period, $q('purpose'), $q('channel', 'string', null, ['mtn', 'orange', 'manual']), $q('beneficiary'), $q('intent_id'),
                $q('kind', 'string', null, ['allocation', 'reversal']), $q('unmapped', 'boolean'),
            ], paginated: true),
            new Operation('GET', '/revenue-share/settlements', 'listRevenueSettlements', 'Settlements to beneficiaries (operators see their own)', $tags, $read,
                [...$period, $q('beneficiary')], paginated: true),
            new Operation('GET', '/revenue-share/rules', 'listRevenueSplitRules', 'Versioned split rules per payment purpose', $tags, $read),
            new Operation('GET', '/revenue-share/statements/{beneficiary}', 'getRevenueShareStatement', 'Statement of a beneficiary over a period', $tags, $read,
                [['name' => 'beneficiary', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']], ...$period],
                responses: [200 => ['description' => 'The statement'], 404 => ['description' => 'Not found']]),
            new Operation('POST', '/revenue-share/settlements', 'recordRevenueSettlement', 'Record a transfer to a beneficiary (finance only)', $tags, 'revenue_share:write',
                requestSchema: ['type' => 'object', 'required' => ['beneficiary', 'amount_minor', 'settled_on', 'reference', 'method'], 'properties' => [
                    'beneficiary' => ['type' => 'string', 'example' => 'opesware'],
                    'amount_minor' => ['type' => 'integer', 'minimum' => 1],
                    'settled_on' => ['type' => 'string', 'format' => 'date'],
                    'reference' => ['type' => 'string', 'maxLength' => 120],
                    'method' => ['type' => 'string', 'enum' => ['bank', 'mtn', 'orange', 'cash']],
                    'notes' => ['type' => ['string', 'null']],
                    'proof' => ['type' => 'string', 'format' => 'binary', 'description' => 'multipart/form-data: PDF/JPG/PNG, max 5 MB'],
                ]],
                responses: [201 => ['description' => 'Recorded'], 409 => ['description' => 'Exceeds the outstanding balance'], 422 => ['description' => 'Invalid']]),
        ];
    }
}
