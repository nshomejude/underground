<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Analytics;

use Shared\Api\OpenApi\Operation;

/** OpenAPI operations contributed by Application\Analytics. */
final class OpenApiOperations
{
    /** @return list<Operation> */
    public static function all(): array
    {
        $date = ['type' => 'string', 'format' => 'date'];
        $range = [
            ['name' => 'from', 'in' => 'query', 'schema' => $date, 'description' => 'First day (default: 29 days before "to")'],
            ['name' => 'to', 'in' => 'query', 'schema' => $date, 'description' => 'Last day (default: today)'],
        ];
        $ops = [];

        foreach (['membership' => 'Membership growth, tier, sector and Cameroon region mix', 'governance' => 'Governance participation and motion turnout',
            'network' => 'Matchmaking volume and opportunities', 'finance' => 'Payments, dues collection, project funding (from outbox events)',
            'api' => 'API usage'] as $section => $summary) {
            $ops[] = new Operation('GET', '/analytics/'.$section, 'getAnalytics'.ucfirst($section), $summary, ['Analytics'], 'analytics:read', parameters: $range);
        }

        $ops[] = new Operation('GET', '/transparency', 'getTransparency', 'Public aggregated statistics (buckets under k=5 suppressed)', ['Analytics']);

        return $ops;
    }
}
