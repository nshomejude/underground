<?php

declare(strict_types=1);

namespace Application\Plans\Commands;

/** Staff approve or decline a plan change request. Handler returns true when the member was upgraded. */
final readonly class DecidePlanChange
{
    public function __construct(
        public int $requestId,
        public int $reviewerId,
        public bool $approve,
        public ?string $responseNote = null,
    ) {}
}
