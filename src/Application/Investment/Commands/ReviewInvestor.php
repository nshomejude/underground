<?php

declare(strict_types=1);

namespace Application\Investment\Commands;

/** Staff admin approves or rejects (or revokes) a user's verified-investor flag. */
final readonly class ReviewInvestor
{
    public function __construct(
        public int $userId,
        public int $actorId,
        public bool $approve,
        public ?string $note = null,
    ) {}
}
