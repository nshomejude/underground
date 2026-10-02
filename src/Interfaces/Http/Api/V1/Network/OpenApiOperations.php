<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Network;

/** The OpenAPI operations contributed by the Plans and Network endpoints. */
final class OpenApiOperations
{
    /** @return list<array{0: string, 1: string, 2: array<string, mixed>}> [method, path, operation spec] */
    public static function all(): array
    {
        $list = static fn (string $id, string $summary, string $scope, string $tag, array $extra = []): array => [
            'operationId' => $id, 'summary' => $summary, 'tags' => [$tag], 'x-scope' => $scope,
            'parameters' => [
                ['name' => 'cursor', 'in' => 'query', 'schema' => ['type' => 'string']],
                ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]],
            ],
            'responses' => ['200' => ['description' => 'A page of results with meta.next_cursor']],
        ] + $extra;

        $op = static fn (string $id, string $summary, string $scope, string $tag, string $ok = '200'): array => [
            'operationId' => $id, 'summary' => $summary, 'tags' => [$tag], 'x-scope' => $scope,
            'responses' => [$ok => ['description' => 'Success'], '403' => ['description' => 'Forbidden (problem+json)'], '422' => ['description' => 'Validation error (problem+json)']],
        ];

        return [
            ['get', '/api/v1/directory', $list('listDirectory', 'Browse listed members', 'directory:read', 'Directory')],
            ['get', '/api/v1/directory/matches', $op('listMatches', 'Suggested matches for the key owner', 'directory:read', 'Directory')],
            ['get', '/api/v1/directory/{slug}', $op('getMember', 'Open a member', 'directory:read', 'Directory')],
            ['get', '/api/v1/profile', $op('getProfile', 'The key owner\'s profile', 'profile:read', 'Profile')],
            ['patch', '/api/v1/profile', $op('updateProfile', 'Change profile fields', 'profile:write', 'Profile')],
            ['get', '/api/v1/connections', $list('listConnections', 'Connections and requests (view=accepted|received|sent|blocked)', 'connections:read', 'Connections')],
            ['post', '/api/v1/connections', $op('requestConnection', 'Ask a member to connect or collaborate', 'connections:write', 'Connections', '201')],
            ['post', '/api/v1/connections/{id}/respond', $op('respondToConnection', 'Accept or decline a request', 'connections:write', 'Connections')],
            ['delete', '/api/v1/connections/{id}', $op('removeConnection', 'Withdraw a pending request or remove a connection', 'connections:write', 'Connections', '204')],
            ['get', '/api/v1/plans', $op('listPlans', 'Membership plans and your standing', 'plans:read', 'Plans')],
            ['get', '/api/v1/plan-requests', $list('listPlanRequests', 'Your plan change requests', 'plans:read', 'Plans')],
            ['post', '/api/v1/plan-requests', $op('requestPlanChange', 'Ask to move to another plan', 'plans:write', 'Plans', '201')],
            ['delete', '/api/v1/plan-requests/{id}', $op('withdrawPlanRequest', 'Withdraw a pending plan request', 'plans:write', 'Plans', '204')],
        ];
    }
}
