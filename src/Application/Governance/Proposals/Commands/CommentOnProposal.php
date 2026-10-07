<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

/** Add a comment, or a reply to a top-level comment (one level of threading). Returns the comment id. */
final readonly class CommentOnProposal
{
    public function __construct(
        public int $proposalId,
        public int $actorId,
        public string $body,
        public ?int $parentId = null,
    ) {}
}
