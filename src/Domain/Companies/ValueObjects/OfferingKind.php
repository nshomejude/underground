<?php

declare(strict_types=1);

namespace Domain\Companies\ValueObjects;

enum OfferingKind: string
{
    case Product = 'product';
    case Service = 'service';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $k): string => $k->value, self::cases());
    }
}
