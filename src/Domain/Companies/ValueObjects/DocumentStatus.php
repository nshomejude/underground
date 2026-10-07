<?php

declare(strict_types=1);

namespace Domain\Companies\ValueObjects;

use Domain\Shared\Exceptions\RuleViolation;

enum DocumentStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    /** A document is reviewed once; a new upload replaces a rejected one. */
    public function assertReviewable(): void
    {
        if ($this !== self::Pending) {
            throw RuleViolation::conflict('This document has already been reviewed.', 'status');
        }
    }
}
