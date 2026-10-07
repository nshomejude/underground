<?php

declare(strict_types=1);

namespace Domain\Investment\ValueObjects;

use Domain\Shared\Exceptions\RuleViolation;

/**
 * Annual financial report: draft -> submitted -> acknowledged | queried.
 * A draft is edited in place. Changing a submitted, acknowledged or queried report is a correction:
 * the previous figures are archived as a revision and the report returns to draft for resubmission.
 */
enum ReportStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Acknowledged = 'acknowledged';
    case Queried = 'queried';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }

    public function isEditedInPlace(): bool
    {
        return $this === self::Draft;
    }

    public function isFinal(): bool
    {
        return $this === self::Submitted || $this === self::Acknowledged;
    }

    public function assertCanSubmit(): void
    {
        if ($this !== self::Draft) {
            throw RuleViolation::conflict('Only a draft report can be submitted.', 'status');
        }
    }

    public function assertCanReview(): void
    {
        if ($this !== self::Submitted) {
            throw RuleViolation::conflict('Only a submitted report can be acknowledged or queried.', 'status');
        }
    }
}
