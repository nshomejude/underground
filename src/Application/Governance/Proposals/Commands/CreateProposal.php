<?php

declare(strict_types=1);

namespace Application\Governance\Proposals\Commands;

/** Draft a proposal (optionally submitting it straight away). `$data` is the proposal form. Returns the proposal id. */
final readonly class CreateProposal
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public int $actorId,
        public array $data,
        public bool $submit = false,
    ) {}
}
