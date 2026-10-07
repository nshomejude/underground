<?php

declare(strict_types=1);

namespace Application\Fees\Queries;

/** Printing options and prices, shown only when a member is about to order a print. */
final readonly class GetPrintOptions
{
    public function __construct(
        public int $userId,
    ) {}
}
