<?php

declare(strict_types=1);

namespace Domain\Companies\ValueObjects;

/** The part a key person plays in the company. */
enum PersonRole: string
{
    case Ceo = 'ceo';
    case Director = 'director';
    case Finance = 'finance';
    case Delegate = 'delegate';
    case Contact = 'contact';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $r): string => $r->value, self::cases());
    }
}
