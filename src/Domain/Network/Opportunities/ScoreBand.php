<?php

declare(strict_types=1);

namespace Domain\Network\Opportunities;

/** Buckets a 0-100 match score so analytics can compare quality across bands. */
final class ScoreBand
{
    public const HIGH = 'high';

    public const MEDIUM = 'medium';

    public const LOW = 'low';

    public const NONE = 'none';

    public const ALL = [self::HIGH, self::MEDIUM, self::LOW, self::NONE];

    /** @param  array{high?: int, medium?: int}  $bounds  inclusive lower bounds */
    public function __construct(private readonly array $bounds = ['high' => 70, 'medium' => 40]) {}

    public function of(?int $score): string
    {
        if ($score === null || $score <= 0) {
            return self::NONE;
        }
        if ($score >= (int) ($this->bounds['high'] ?? 70)) {
            return self::HIGH;
        }
        if ($score >= (int) ($this->bounds['medium'] ?? 40)) {
            return self::MEDIUM;
        }

        return self::LOW;
    }
}
