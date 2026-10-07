<?php

declare(strict_types=1);

namespace Application\RevenueSharing\Queries;

/** Statement of a beneficiary (e.g. Opesware) over a period. An operator may only read its own (404 otherwise). */
final readonly class GetBeneficiaryStatement
{
    public function __construct(public int $actorId, public string $beneficiary, public ?string $from = null, public ?string $to = null) {}
}
