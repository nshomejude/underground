<?php

declare(strict_types=1);

namespace Interfaces\Http\Proposals\Api;

use Domain\Governance\Proposals\ProposalCategory;
use Shared\Api\OpenApi\Operation;
use Shared\Api\OpenApi\Registry;

/** Describes the proposal operations for the generated OpenAPI document. */
final class ProposalOperations
{
    public static function register(Registry $registry): void
    {
        $proposal = ['type' => 'object', 'required' => ['title', 'problem', 'proposed_change', 'category'], 'properties' => [
            'title' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 160],
            'problem' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 5000],
            'proposed_change' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 5000],
            'rationale' => ['type' => 'string', 'maxLength' => 5000],
            'category' => ['enum' => ProposalCategory::values()],
            'sector' => ['type' => 'string', 'maxLength' => 80],
            'attachments' => ['type' => 'array', 'maxItems' => 5, 'items' => ['type' => 'object', 'required' => ['url'], 'properties' => [
                'name' => ['type' => 'string', 'maxLength' => 120],
                'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'An https link to the supporting document'],
            ]]],
            'submit' => ['type' => 'boolean', 'description' => 'Submit to the membership straight away'],
        ]];

        $comment = ['type' => 'object', 'required' => ['body'], 'properties' => [
            'body' => ['type' => 'string', 'maxLength' => 2000],
            'parent_id' => ['type' => 'integer', 'description' => 'Reply to this comment'],
        ]];

        $tags = ['Proposals'];

        $registry->add(
            new Operation('GET', '/proposals', 'listProposals', 'List proposals (status, category, sector, q, mine, supported)', $tags, 'proposals:read', paginated: true),
            new Operation('GET', '/proposals/{proposal}', 'getProposal', 'Read a proposal and what you may do with it', $tags, 'proposals:read'),
            new Operation('GET', '/proposals/{proposal}/comments', 'listProposalComments', 'Read the discussion (oldest first)', $tags, 'proposals:read', paginated: true),
            new Operation('POST', '/proposals', 'createProposal', 'Draft (or submit) a proposal', $tags, 'proposals:write', requestSchema: $proposal, responses: [201 => ['description' => 'Proposal created']]),
            new Operation('PUT', '/proposals/{proposal}', 'updateProposal', 'Edit a draft or a proposal sent back for changes', $tags, 'proposals:write', requestSchema: $proposal),
            new Operation('POST', '/proposals/{proposal}/submit', 'submitProposal', 'Submit to the membership for support', $tags, 'proposals:write'),
            new Operation('POST', '/proposals/{proposal}/support', 'supportProposal', 'Co-sign a proposal (members in good standing)', $tags, 'proposals:write'),
            new Operation('DELETE', '/proposals/{proposal}/support', 'withdrawProposalSupport', 'Withdraw your co-signature', $tags, 'proposals:write'),
            new Operation('POST', '/proposals/{proposal}/comments', 'commentOnProposal', 'Comment or reply', $tags, 'proposals:write', requestSchema: $comment, responses: [201 => ['description' => 'Comment posted']]),
            new Operation('POST', '/proposals/{proposal}/comments/{comment}/report', 'reportProposalComment', 'Report a comment for moderation', $tags, 'proposals:write',
                requestSchema: ['type' => 'object', 'properties' => ['reason' => ['type' => 'string', 'maxLength' => 500]]],
                responses: [202 => ['description' => 'Report accepted']]),
        );
    }
}
