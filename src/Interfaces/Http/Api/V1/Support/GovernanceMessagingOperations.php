<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Support;

use Shared\Api\OpenApi\Registry;

/**
 * Describes the Messaging and Governance operations for the generated OpenAPI document. Kept in one place
 * (and the only caller of the registry) so adapting to the core's final registry signature is one edit.
 */
final class GovernanceMessagingOperations
{
    public static function register(): void
    {
        foreach (self::operations() as [$method, $path, $summary, $scope, $tag, $status]) {
            Registry::register($method, $path, [
                'operationId' => strtolower($method).str_replace(['/', '{', '}'], ['_', '', ''], $path),
                'summary' => $summary,
                'tags' => [$tag],
                'security' => [['apiKey' => [$scope]]],
                'responses' => [
                    (string) $status => ['description' => 'Success'],
                    '401' => ['description' => 'Missing or invalid API key'],
                    '403' => ['description' => 'Scope missing or not eligible'],
                    '404' => ['description' => 'Not found or not visible to the caller'],
                    '422' => ['description' => 'Rule violation or invalid input'],
                    '429' => ['description' => 'Tier rate limit exceeded'],
                ],
            ]);
        }
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: int}> */
    private static function operations(): array
    {
        return [
            ['GET', '/conversations', 'List your open conversations', 'messages:read', 'Messaging', 200],
            ['GET', '/conversations/{conversation}/messages', 'List or poll messages in a conversation', 'messages:read', 'Messaging', 200],
            ['POST', '/conversations/{conversation}/messages', 'Send a message', 'messages:write', 'Messaging', 201],
            ['POST', '/conversations/{conversation}/read', 'Mark the conversation read', 'messages:write', 'Messaging', 200],
            ['POST', '/conversations/{conversation}/messages/{message}/report', 'Report a message for review', 'messages:write', 'Messaging', 202],
            ['GET', '/motions', 'List motions (open, decided or your own)', 'motions:read', 'Governance', 200],
            ['GET', '/motions/{motion}', 'Read a motion, your ballot and the results you may see', 'motions:read', 'Governance', 200],
            ['POST', '/motions', 'Open a motion', 'motions:create', 'Governance', 201],
            ['PUT', '/motions/{motion}', 'Edit a motion', 'motions:create', 'Governance', 200],
            ['POST', '/motions/{motion}/publish', 'Publish a draft motion', 'motions:create', 'Governance', 200],
            ['POST', '/motions/{motion}/cancel', 'Cancel a motion', 'motions:create', 'Governance', 200],
            ['POST', '/motions/{motion}/votes', 'Cast or change your ballot', 'motions:vote', 'Governance', 201],
        ];
    }
}
