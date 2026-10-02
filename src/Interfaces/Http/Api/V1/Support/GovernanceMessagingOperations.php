<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Support;

use Shared\Api\OpenApi\Operation;
use Shared\Api\OpenApi\Registry;

/** Describes the Messaging and Governance operations for the generated OpenAPI document. */
final class GovernanceMessagingOperations
{
    public static function register(Registry $registry): void
    {
        $motion = ['type' => 'object', 'required' => ['title', 'kind', 'min_tier_rank', 'quorum', 'closes_at', 'show_results'], 'properties' => [
            'title' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 160],
            'summary' => ['type' => 'string', 'maxLength' => 400],
            'body' => ['type' => 'string', 'maxLength' => 8000],
            'kind' => ['enum' => ['decision', 'election', 'poll']],
            'min_tier_rank' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 3],
            'options' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Choices for elections and polls (2 to 8)'],
            'quorum' => ['type' => 'integer', 'minimum' => 1],
            'pass_threshold' => ['type' => 'number', 'minimum' => 50, 'maximum' => 100],
            'show_results' => ['enum' => ['after_close', 'live']],
            'opens_at' => ['type' => 'string', 'format' => 'date-time'],
            'closes_at' => ['type' => 'string', 'format' => 'date-time'],
            'anonymous' => ['type' => 'boolean'],
            'allow_change' => ['type' => 'boolean'],
            'weighted' => ['type' => 'boolean'],
            'publish' => ['type' => 'boolean'],
        ]];

        $registry->add(
            new Operation('GET', '/conversations', 'listConversations', 'List your open conversations', ['Messaging'], 'messages:read'),
            new Operation('GET', '/conversations/{conversation}/messages', 'listMessages', 'List or poll messages (direction=older|newer)', ['Messaging'], 'messages:read', paginated: true),
            new Operation('POST', '/conversations/{conversation}/messages', 'sendMessage', 'Send a message', ['Messaging'], 'messages:write',
                requestSchema: ['type' => 'object', 'required' => ['body'], 'properties' => ['body' => ['type' => 'string', 'maxLength' => 2000]]],
                responses: [201 => ['description' => 'Message sent']]),
            new Operation('POST', '/conversations/{conversation}/read', 'markConversationRead', 'Mark the conversation read', ['Messaging'], 'messages:write'),
            new Operation('POST', '/conversations/{conversation}/messages/{message}/report', 'reportMessage', 'Report a message for review', ['Messaging'], 'messages:write',
                requestSchema: ['type' => 'object', 'properties' => ['reason' => ['type' => 'string', 'maxLength' => 500]]],
                responses: [202 => ['description' => 'Report accepted']]),
            new Operation('GET', '/motions', 'listMotions', 'List motions (bucket=open|decided|mine)', ['Governance'], 'motions:read', paginated: true),
            new Operation('GET', '/motions/{motion}', 'getMotion', 'Read a motion, your ballot and the results you may see', ['Governance'], 'motions:read'),
            new Operation('POST', '/motions', 'createMotion', 'Open a motion', ['Governance'], 'motions:create', requestSchema: $motion, responses: [201 => ['description' => 'Motion created']]),
            new Operation('PUT', '/motions/{motion}', 'updateMotion', 'Edit a motion', ['Governance'], 'motions:create', requestSchema: $motion),
            new Operation('POST', '/motions/{motion}/publish', 'publishMotion', 'Publish a draft motion', ['Governance'], 'motions:create'),
            new Operation('POST', '/motions/{motion}/cancel', 'cancelMotion', 'Cancel a motion', ['Governance'], 'motions:create',
                requestSchema: ['type' => 'object', 'properties' => ['reason' => ['type' => 'string', 'maxLength' => 300]]]),
            new Operation('POST', '/motions/{motion}/votes', 'castVote', 'Cast or change your ballot', ['Governance'], 'motions:vote',
                requestSchema: ['type' => 'object', 'required' => ['choice'], 'properties' => ['choice' => ['type' => 'string'], 'comment' => ['type' => 'string', 'maxLength' => 500]]],
                responses: [201 => ['description' => 'Ballot recorded']]),
        );
    }
}
