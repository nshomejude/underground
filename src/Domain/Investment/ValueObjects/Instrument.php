<?php

declare(strict_types=1);

namespace Domain\Investment\ValueObjects;

enum Instrument: string
{
    case Equity = 'equity';
    case Debt = 'debt';
    case Grant = 'grant';
    case RevenueShare = 'revenue_share';
    case Other = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $i): string => $i->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::Equity => 'Equity',
            self::Debt => 'Debt / loan',
            self::Grant => 'Grant',
            self::RevenueShare => 'Revenue share',
            self::Other => 'Other',
        };
    }
}
