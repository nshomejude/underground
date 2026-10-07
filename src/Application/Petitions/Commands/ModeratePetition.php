<?php

declare(strict_types=1);

namespace Application\Petitions\Commands;

/** An admin approves (opens for signatures) or rejects a submitted petition. */
final readonly class ModeratePetition
{
    public function __construct(
        public int $petitionId,
        public int $adminId,
        public bool $approve,
        public ?string $note = null,
    ) {}
}
