<?php

declare(strict_types=1);

namespace Domain\Membership\ValueObjects;

/**
 * Administrative standing of an approved member, independent of the
 * application review status (which ends at Approved). A suspension can be
 * lifted; revoking ends the membership and archiving closes the record for good.
 */
enum MemberStanding: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Revoked = 'revoked';
    case Archived = 'archived';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Active => [self::Suspended, self::Revoked, self::Archived],
            self::Suspended => [self::Active, self::Revoked, self::Archived],
            self::Revoked => [self::Archived],
            self::Archived => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /** Danger-zone targets: they need a reason and a typed confirmation. */
    public function isDangerous(): bool
    {
        return $this !== self::Active;
    }
}
