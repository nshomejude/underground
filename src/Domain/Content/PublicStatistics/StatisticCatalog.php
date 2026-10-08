<?php

declare(strict_types=1);

namespace Domain\Content\PublicStatistics;

use Domain\Shared\Exceptions\RuleViolation;

/**
 * The public marketing figures (homepage stats strip, Adhésion and services bands).
 * Each figure is either computed from real data ("live", only where a live source
 * exists) or entered by an admin with an "as of" date ("manual").
 */
final class StatisticCatalog
{
    public const MODE_LIVE = 'live';

    public const MODE_MANUAL = 'manual';

    /** key => [icon, has a live source]. Order = display order of the homepage strip. */
    public const KEYS = [
        'members' => ['users', true],
        'regions' => ['map', true],
        'sectors' => ['cog', true],
        'programmes' => ['trending-up', true],
        'partnerships' => ['handshake', true],
        'years' => ['calendar', false],
        'satisfaction' => ['shield-check', false],
        'secure' => ['lock', false],
    ];

    /** The six figures of the homepage / About stats strip. */
    public const HOMEPAGE = ['members', 'regions', 'sectors', 'programmes', 'partnerships', 'years'];

    public static function exists(string $key): bool
    {
        return isset(self::KEYS[$key]);
    }

    public static function hasLiveSource(string $key): bool
    {
        return self::KEYS[$key][1] ?? false;
    }

    public static function icon(string $key): string
    {
        return self::KEYS[$key][0] ?? 'circle';
    }

    public static function defaultMode(string $key): string
    {
        return self::hasLiveSource($key) ? self::MODE_LIVE : self::MODE_MANUAL;
    }

    /**
     * Business rule for one figure's settings.
     *
     * @throws RuleViolation
     */
    public static function assertValid(string $key, string $mode, ?string $value): void
    {
        if (! self::exists($key)) {
            throw RuleViolation::invalid(sprintf('"%s" is not a public statistic.', $key), 'stats');
        }
        if ($mode === self::MODE_LIVE && ! self::hasLiveSource($key)) {
            throw RuleViolation::invalid('This figure has no live data source; enter it manually.', "stats.{$key}.mode");
        }
        if ($mode === self::MODE_MANUAL && trim((string) $value) === '') {
            throw RuleViolation::invalid('A manual figure needs a value.', "stats.{$key}.value");
        }
    }
}
