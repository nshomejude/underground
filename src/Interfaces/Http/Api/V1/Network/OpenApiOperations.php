<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Network;

use Shared\Api\OpenApi\Operation;

/** The OpenAPI operations contributed by the Plans and Network endpoints. */
final class OpenApiOperations
{
    /** @return list<Operation> */
    public static function all(): array
    {
        $str = ['type' => 'string'];
        $strings = ['type' => 'array', 'items' => $str];
        $created = [201 => ['description' => 'Created']];

        return [
            new Operation('GET', '/directory', 'listDirectory', 'Browse listed members', ['Directory'], 'directory:read', paginated: true, parameters: [
                ['name' => 'q', 'in' => 'query', 'schema' => $str],
                ['name' => 'sector[]', 'in' => 'query', 'schema' => $strings],
                ['name' => 'role', 'in' => 'query', 'schema' => $str],
                ['name' => 'tier', 'in' => 'query', 'schema' => $str],
                ['name' => 'country', 'in' => 'query', 'schema' => $str],
            ]),
            new Operation('GET', '/directory/matches', 'listMatches', 'Suggested matches for the key owner', ['Directory'], 'directory:read'),
            new Operation('GET', '/directory/{slug}', 'getMember', 'Open a member by profile slug', ['Directory'], 'directory:read'),
            new Operation('GET', '/profile', 'getProfile', "The key owner's profile", ['Profile'], 'profile:read'),
            new Operation('PATCH', '/profile', 'updateProfile', 'Change any subset of profile fields', ['Profile'], 'profile:write', requestSchema: ['type' => 'object']),
            new Operation('GET', '/connections', 'listConnections', 'Connections and requests', ['Connections'], 'connections:read', paginated: true, parameters: [
                ['name' => 'view', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['accepted', 'received', 'sent', 'blocked']]],
            ]),
            new Operation('POST', '/connections', 'requestConnection', 'Ask a member to connect or collaborate', ['Connections'], 'connections:write', requestSchema: [
                'type' => 'object', 'required' => ['member', 'kind', 'message'],
                'properties' => ['member' => $str, 'kind' => ['type' => 'string', 'enum' => ['connect', 'collaborate']], 'message' => $str, 'topic' => $str, 'sectors' => $strings],
            ], responses: $created),
            new Operation('POST', '/connections/{id}/respond', 'respondToConnection', 'Accept or decline a request', ['Connections'], 'connections:write', requestSchema: [
                'type' => 'object', 'required' => ['action'], 'properties' => ['action' => ['type' => 'string', 'enum' => ['accept', 'decline']]],
            ]),
            new Operation('DELETE', '/connections/{id}', 'removeConnection', 'Withdraw a pending request or remove a connection', ['Connections'], 'connections:write', responses: [204 => ['description' => 'Removed']]),
            new Operation('GET', '/plans', 'listPlans', 'Membership plans and where the key owner stands', ['Plans'], 'plans:read'),
            new Operation('GET', '/plan-requests', 'listPlanRequests', 'Your plan change requests', ['Plans'], 'plans:read', paginated: true),
            new Operation('POST', '/plan-requests', 'requestPlanChange', 'Ask to move to another plan', ['Plans'], 'plans:write', requestSchema: [
                'type' => 'object', 'required' => ['plan_id'], 'properties' => ['plan_id' => ['type' => 'integer'], 'note' => $str, 'amount' => ['type' => 'number']],
            ], responses: $created),
            new Operation('DELETE', '/plan-requests/{id}', 'withdrawPlanRequest', 'Withdraw a pending plan request', ['Plans'], 'plans:write', responses: [204 => ['description' => 'Withdrawn']]),
        ];
    }
}
