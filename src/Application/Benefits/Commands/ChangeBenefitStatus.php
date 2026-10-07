<?php

declare(strict_types=1);

namespace Application\Benefits\Commands;

/** Staff publish, pause or archive a benefit (status is a BenefitStatus value). */
final readonly class ChangeBenefitStatus
{
    public function __construct(public int $benefitId, public string $status, public int $actorId) {}
}
