<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

/** Either party moves a deal along the pipeline (lead → contacted → negotiating → won | lost). */
final readonly class AdvanceDealStage
{
    public function __construct(
        public int $dealId,
        public int $actorId,
        public string $stage,
        public ?int $valueMinor = null,
        public ?string $lostReason = null,
    ) {}
}
