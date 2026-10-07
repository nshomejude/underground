<?php

declare(strict_types=1);

namespace Application\Benefits\Queries;

/** Staff report: vouchers claimed and redeemed per partner and month, with the estimated value delivered. */
final readonly class RedemptionReport
{
    public function __construct(public int $actorId, public string $from, public string $to) {}
}
