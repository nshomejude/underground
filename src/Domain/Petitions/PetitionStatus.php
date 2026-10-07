<?php

declare(strict_types=1);

namespace Domain\Petitions;

/**
 * draft (submitted, awaiting moderation) -> open | rejected; open -> closed; closed (succeeded) -> delivered.
 */
enum PetitionStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Rejected = 'rejected';
    case Closed = 'closed';
    case Delivered = 'delivered';

    /** Statuses any member (and the public) may see. */
    public static function public(): array
    {
        return [self::Open->value, self::Closed->value, self::Delivered->value];
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Awaiting moderation',
            self::Open => 'Open for signatures',
            self::Rejected => 'Rejected',
            self::Closed => 'Closed',
            self::Delivered => 'Delivered',
        };
    }
}
