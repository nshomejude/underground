<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

/** The author edits a draft, or a proposal sent back for changes (optionally resubmitting it). */
final readonly class UpdateProposal
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public int $proposalId,
        public int $actorId,
        public array $data,
        public bool $submit = false,
    ) {}
}
