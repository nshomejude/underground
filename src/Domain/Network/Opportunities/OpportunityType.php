<?php

declare(strict_types=1);

namespace Domain\Network\Opportunities;

/** What a member is posting: they want to buy, to sell, to find a partner, or they run a tender. */
enum OpportunityType: string
{
    case Buy = 'buy';
    case Sell = 'sell';
    case Partner = 'partner';
    case Tender = 'tender';

    /**
     * Supply-chain roles a company should hold to answer this kind of posting.
     *
     * @return list<string>
     */
    public function answeringRoles(): array
    {
        return match ($this) {
            self::Buy => ['producer', 'manufacturer', 'distributor'],
            self::Sell => ['buyer', 'distributor'],
            self::Partner => [],
            self::Tender => ['developer', 'manufacturer', 'technology', 'advisor', 'producer'],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Buy => 'Buying',
            self::Sell => 'Selling',
            self::Partner => 'Partnership',
            self::Tender => 'Tender',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $t): string => $t->value, self::cases());
    }
}
