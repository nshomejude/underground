<?php

declare(strict_types=1);

namespace Application\Fees\Commands;

/** Staff change the price of a printing service. */
final readonly class SaveFeePrice
{
    public function __construct(
        public int $actorId,
        public string $code,
        public int $amountMinor,
    ) {}
}
