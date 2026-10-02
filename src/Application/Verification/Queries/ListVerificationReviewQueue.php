<?php

declare(strict_types=1);

namespace Application\Verification\Queries;

use Domain\Verification\VerificationKind;

/** Staff review queue. Handler returns Collection of array{kind, row, at}. */
final readonly class ListVerificationReviewQueue
{
    public function __construct(
        public ?VerificationKind $type = null,
        public string $status = 'pending',
        public string $search = '',
        public bool $oldestFirst = true,
    ) {}
}
