<?php

declare(strict_types=1);

namespace Domain\Companies\ValueObjects;

/** What a user may do for the company they act for. */
enum CompanyRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Staff = 'staff';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $r): string => $r->value, self::cases());
    }

    /** Owners and admins edit the profile, catalogue, people, branches and documents. */
    public function canManageProfile(): bool
    {
        return $this !== self::Staff;
    }

    /** Only owners add or remove the company's users. */
    public function canManageMembers(): bool
    {
        return $this === self::Owner;
    }
}
