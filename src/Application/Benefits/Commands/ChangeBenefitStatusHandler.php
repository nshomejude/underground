<?php

declare(strict_types=1);

namespace Application\Benefits\Commands;

use Application\Benefits\Support\BenefitAudit;
use Domain\Benefits\BenefitStatus;
use Domain\Benefits\Ports\MemberTiers;
use Domain\Shared\Exceptions\RuleViolation;
use Infrastructure\Benefits\Models\Benefit;

final class ChangeBenefitStatusHandler
{
    public function __construct(
        private readonly MemberTiers $tiers,
        private readonly BenefitAudit $audit,
    ) {}

    public function __invoke(ChangeBenefitStatus $command): void
    {
        if (! $this->tiers->isAdmin($command->actorId)) {
            throw RuleViolation::forbidden('Only staff may manage benefits.');
        }

        $to = BenefitStatus::tryFrom($command->status)
            ?? throw RuleViolation::invalid('Unknown status.', 'status');

        $benefit = Benefit::query()->lockForUpdate()->find($command->benefitId)
            ?? throw RuleViolation::notFound('Benefit not found.');

        $from = $benefit->status;
        if ($from === $to) {
            return;
        }
        if ($from === BenefitStatus::Archived) {
            throw RuleViolation::conflict('An archived benefit cannot change status.', 'status');
        }
        if ($to === BenefitStatus::Draft) {
            throw RuleViolation::conflict('A benefit cannot go back to draft.', 'status');
        }

        $benefit->forceFill(['status' => $to])->save();
        $this->audit->record('benefit', 'status_changed', $benefit->id, $command->actorId, ['from' => $from->value, 'to' => $to->value]);
    }
}
