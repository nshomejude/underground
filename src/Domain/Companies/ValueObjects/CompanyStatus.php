<?php

declare(strict_types=1);

namespace Domain\Companies\ValueObjects;

use Domain\Shared\Exceptions\RuleViolation;

/** Lifecycle of a member company in the registry. */
enum CompanyStatus: string
{
    case Prospect = 'prospect';
    case Active = 'active';
    case Suspended = 'suspended';
    case Lapsed = 'lapsed';
    case Exited = 'exited';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $s): string => $s->value, self::cases());
    }

    /** Only active companies are visible in listings, the API directory and the public directory query. */
    public function isListed(): bool
    {
        return $this === self::Active;
    }

    public function canMoveTo(self $to): bool
    {
        if ($to === $this) {
            return false;
        }

        // An exited company is re-admitted as a prospect, never straight back to active.
        return $this !== self::Exited || $to === self::Prospect;
    }

    public function assertCanMoveTo(self $to): void
    {
        if (! $this->canMoveTo($to)) {
            throw RuleViolation::conflict("A company cannot move from {$this->value} to {$to->value}.", 'status');
        }
    }
}
