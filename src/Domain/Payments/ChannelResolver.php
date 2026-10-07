<?php

declare(strict_types=1);

namespace Domain\Payments;

/**
 * Picks the mobile-money channel from the national number prefix. Ranges come from config
 * (they change as operators get new blocks); the longest matching prefix wins.
 */
final readonly class ChannelResolver
{
    /** @param array<string, list<string>> $prefixes channel => national-number prefixes */
    public function __construct(private array $prefixes) {}

    public function resolve(Msisdn $msisdn): ?string
    {
        $national = $msisdn->national();
        $best = null;
        $bestLength = 0;

        foreach ($this->prefixes as $channel => $prefixes) {
            foreach ($prefixes as $prefix) {
                $prefix = (string) $prefix;
                if (strlen($prefix) > $bestLength && str_starts_with($national, $prefix)) {
                    $best = (string) $channel;
                    $bestLength = strlen($prefix);
                }
            }
        }

        return $best;
    }
}
