<?php

declare(strict_types=1);

namespace Application\Benefits\Commands;

/** A member claims a voucher for a benefit. The handler returns the new voucher id. */
final readonly class ClaimBenefit
{
    public function __construct(public int $benefitId, public int $memberId) {}
}
