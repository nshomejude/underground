<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Opportunities;

use Domain\Network\Opportunities\DealStage;
use Domain\Network\Opportunities\OpportunityType;
use Shared\Api\OpenApi\Operation;

/** The OpenAPI operations contributed by the opportunities, deals and matchmaking endpoints. */
final class OpenApiOperations
{
    /** @return list<Operation> */
    public static function all(): array
    {
        $str = ['type' => 'string'];
        $int = ['type' => 'integer'];
        $strings = ['type' => 'array', 'items' => $str];
        $nullableInt = ['type' => ['integer', 'null']];
        $created = [201 => ['description' => 'Created']];
        $opportunityBody = [
            'type' => 'object',
            'properties' => [
                'type' => ['type' => 'string', 'enum' => OpportunityType::values()],
                'title' => $str,
                'description' => $str,
                'sectors' => $strings,
                'wanted_roles' => $strings,
                'region' => $str,
                'value_min_minor' => $nullableInt,
                'value_max_minor' => $nullableInt,
                'currency' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 3],
                'deadline' => ['type' => 'string', 'format' => 'date'],
                'visibility' => ['type' => 'string', 'enum' => ['members', 'connections']],
            ],
        ];
        $match = ['type' => 'object', 'properties' => [
            'score' => $int, 'band' => ['type' => 'string', 'enum' => ['high', 'medium', 'low', 'none']], 'reasons' => $strings,
        ]];

        return [
            new Operation('GET', '/opportunities', 'listOpportunities', 'Open opportunities you may see (or your own with mine=1)', ['Opportunities'], 'opportunities:read', paginated: true, parameters: [
                ['name' => 'mine', 'in' => 'query', 'schema' => ['type' => 'boolean']],
                ['name' => 'type', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => OpportunityType::values()]],
                ['name' => 'status', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['open', 'closed', 'withdrawn']]],
                ['name' => 'sector[]', 'in' => 'query', 'schema' => $strings],
                ['name' => 'region', 'in' => 'query', 'schema' => $str],
                ['name' => 'q', 'in' => 'query', 'schema' => $str],
            ]),
            new Operation('POST', '/opportunities', 'createOpportunity', 'Post a buy, sell, partner or tender opportunity', ['Opportunities'], 'opportunities:write',
                requestSchema: $opportunityBody + ['required' => ['type', 'title', 'description', 'sectors']], responses: $created),
            new Operation('GET', '/opportunities/{id}', 'getOpportunity', 'One opportunity, with why it fits you', ['Opportunities'], 'opportunities:read'),
            new Operation('PATCH', '/opportunities/{id}', 'updateOpportunity', 'Edit your open opportunity', ['Opportunities'], 'opportunities:write', requestSchema: $opportunityBody),
            new Operation('POST', '/opportunities/{id}/status', 'changeOpportunityStatus', 'Close or withdraw your opportunity', ['Opportunities'], 'opportunities:write', requestSchema: [
                'type' => 'object', 'required' => ['status'], 'properties' => ['status' => ['type' => 'string', 'enum' => ['closed', 'withdrawn']]],
            ]),
            new Operation('DELETE', '/opportunities/{id}', 'withdrawOpportunity', 'Withdraw your opportunity', ['Opportunities'], 'opportunities:write', responses: [204 => ['description' => 'Withdrawn']]),
            new Operation('GET', '/opportunities/{id}/matches', 'listOpportunityMatches', 'Companies that fit your opportunity, with reasons', ['Opportunities', 'Matchmaking'], 'opportunities:read', parameters: [
                ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50]],
            ], responses: [200 => ['description' => 'OK', 'schema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => $match]]]]]),
            new Operation('POST', '/opportunities/{id}/responses', 'respondToOpportunity', 'Express interest in an opportunity', ['Opportunities'], 'opportunities:write', requestSchema: [
                'type' => 'object', 'required' => ['message'], 'properties' => ['message' => $str],
            ], responses: $created),
            new Operation('GET', '/opportunities/{id}/responses', 'listOpportunityResponses', 'Expressions of interest on your opportunity', ['Opportunities'], 'opportunities:read', paginated: true),
            new Operation('POST', '/opportunities/{id}/responses/{responseId}/decision', 'decideOpportunityResponse', 'Accept (opens a deal) or decline a response', ['Opportunities'], 'opportunities:write', requestSchema: [
                'type' => 'object', 'required' => ['action'], 'properties' => ['action' => ['type' => 'string', 'enum' => ['accept', 'decline']]],
            ]),
            new Operation('GET', '/deals', 'listDeals', 'Deals you are a party to', ['Deals'], 'deals:read', paginated: true, parameters: [
                ['name' => 'stage', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => DealStage::values()]],
            ]),
            new Operation('POST', '/deals', 'createDeal', 'Log a deal with a connection or opportunity counterparty', ['Deals'], 'deals:write', requestSchema: [
                'type' => 'object', 'required' => ['member', 'title'],
                'properties' => ['member' => $str, 'title' => $str, 'value_minor' => $nullableInt, 'currency' => $str, 'opportunity_id' => $nullableInt,
                    'stage' => ['type' => 'string', 'enum' => ['lead', 'contacted', 'negotiating']]],
            ], responses: $created),
            new Operation('GET', '/deals/{id}', 'getDeal', 'One deal with its stage history', ['Deals'], 'deals:read'),
            new Operation('POST', '/deals/{id}/stage', 'advanceDealStage', 'Move a deal along the pipeline', ['Deals'], 'deals:write', requestSchema: [
                'type' => 'object', 'required' => ['stage'],
                'properties' => ['stage' => ['type' => 'string', 'enum' => DealStage::values()], 'value_minor' => $nullableInt, 'lost_reason' => $str],
            ]),
            new Operation('GET', '/deals/stats', 'getMyMatchmakingStats', 'Your matchmaking funnel, deals and value won', ['Deals', 'Matchmaking'], 'deals:read', parameters: [
                ['name' => 'from', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date']],
                ['name' => 'to', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date']],
            ]),
            new Operation('GET', '/matches', 'listMemberMatches', 'Suggested members with score, band and why they matched', ['Matchmaking'], 'directory:read', parameters: [
                ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50]],
            ]),
            new Operation('GET', '/matches/opportunities', 'listMatchedOpportunities', 'Open opportunities that fit your company', ['Matchmaking'], 'opportunities:read', parameters: [
                ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50]],
            ]),
            new Operation('POST', '/matches/feedback', 'rateMatch', 'Say whether a suggested match was useful', ['Matchmaking'], 'matches:write', requestSchema: [
                'type' => 'object', 'required' => ['subject_type', 'subject', 'useful'],
                'properties' => ['subject_type' => ['type' => 'string', 'enum' => ['member', 'opportunity']], 'subject' => $str, 'useful' => ['type' => 'boolean'], 'reasons' => $strings],
            ], responses: $created),
        ];
    }
}
