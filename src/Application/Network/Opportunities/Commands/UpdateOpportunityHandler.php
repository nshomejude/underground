<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Commands;

use Application\Network\Opportunities\Support\OpportunityAccess;
use Application\Network\Support\ViewerStatus;
use DateTimeImmutable;
use Domain\Network\Opportunities\OpportunityRules;
use Domain\Shared\Exceptions\RuleViolation;

final class UpdateOpportunityHandler
{
    private const EDITABLE = [
        'title', 'description', 'sectors', 'wanted_roles', 'region',
        'value_min_minor', 'value_max_minor', 'currency', 'deadline', 'visibility',
    ];

    public function __construct(
        private readonly ViewerStatus $viewers,
        private readonly OpportunityAccess $access,
        private readonly OpportunityRules $rules,
    ) {}

    public function __invoke(UpdateOpportunity $command): void
    {
        $this->viewers->requireNetworkAccess($command->actorId);
        $record = $this->access->owned($command->actorId, $command->opportunityId, lock: true);

        if ($record->status !== OpportunityRules::STATUS_OPEN) {
            throw RuleViolation::conflict('Only an open opportunity can be edited.');
        }

        $changes = array_intersect_key($command->changes, array_flip(self::EDITABLE));
        foreach (['title', 'description', 'region'] as $text) {
            if (array_key_exists($text, $changes) && is_string($changes[$text])) {
                $changes[$text] = trim($changes[$text]) === '' && $text === 'region' ? null : trim($changes[$text]);
            }
        }
        if (isset($changes['currency'])) {
            $changes['currency'] = strtoupper((string) $changes['currency']);
        }

        $min = array_key_exists('value_min_minor', $changes) ? $changes['value_min_minor'] : $record->value_min_minor;
        $max = array_key_exists('value_max_minor', $changes) ? $changes['value_max_minor'] : $record->value_max_minor;
        $this->rules->assertValueRange($min === null ? null : (int) $min, $max === null ? null : (int) $max);

        if (array_key_exists('deadline', $changes) && $changes['deadline'] !== null) {
            $this->rules->assertDeadline(new DateTimeImmutable((string) $changes['deadline']), now()->toDateTimeImmutable());
        }

        $record->fill($changes)->save();
    }
}
