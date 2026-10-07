<?php

declare(strict_types=1);

namespace Domain\Investment\ValueObjects;

use Domain\Shared\Exceptions\RuleViolation;

/** Funding round lifecycle: draft -> published -> closed (funded|withdrawn). A draft may also be withdrawn. */
enum OpportunityStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Closed = 'closed';

    public function isEditable(): bool
    {
        return $this !== self::Closed;
    }

    public function assertCanPublish(): void
    {
        if ($this !== self::Draft) {
            throw RuleViolation::conflict('Only a draft can be published.', 'status');
        }
    }

    public function assertCanClose(CloseReason $reason): void
    {
        if ($this === self::Closed) {
            throw RuleViolation::conflict('This round is already closed.', 'status');
        }

        if ($this === self::Draft && $reason === CloseReason::Funded) {
            throw RuleViolation::conflict('A draft that was never published cannot be marked funded.', 'status');
        }
    }
}
