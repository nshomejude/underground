<?php

declare(strict_types=1);

namespace Domain\Membership\ValueObjects;

use Domain\Shared\Exceptions\RuleViolation;

/**
 * The marketing copy of a membership tier, per locale: the turnover band label
 * ("CA ≤ 10 millions FCFA"), a short audience line and a feature checklist.
 * French is the reference locale; a missing English value falls back to French
 * (and vice versa), so a half-translated tier still renders.
 */
final readonly class TierPublicContent
{
    public const LOCALES = ['fr', 'en'];

    public const MAX_FEATURES = 8;

    public const MAX_BAND = 80;

    public const MAX_AUDIENCE = 160;

    public const MAX_FEATURE = 120;

    /** @param array<string, array{band: ?string, audience: ?string, features: list<string>}> $copy */
    private function __construct(private array $copy) {}

    /**
     * @param  array<string, array{band?: ?string, audience?: ?string, features?: list<string>|string|null}>  $input
     *
     * @throws RuleViolation when a value is too long or there are too many features
     */
    public static function fromArray(array $input): self
    {
        $copy = [];
        foreach (self::LOCALES as $locale) {
            $row = $input[$locale] ?? [];
            $band = self::clean($row['band'] ?? null);
            $audience = self::clean($row['audience'] ?? null);
            $features = $row['features'] ?? [];
            if (is_string($features)) {
                $features = preg_split('/\R/', $features) ?: [];
            }
            $features = array_values(array_filter(array_map(fn ($f): ?string => self::clean(is_string($f) ? $f : null), (array) $features)));

            if ($band !== null && mb_strlen($band) > self::MAX_BAND) {
                throw RuleViolation::invalid(sprintf('The band label may not exceed %d characters.', self::MAX_BAND), "band_{$locale}");
            }
            if ($audience !== null && mb_strlen($audience) > self::MAX_AUDIENCE) {
                throw RuleViolation::invalid(sprintf('The audience line may not exceed %d characters.', self::MAX_AUDIENCE), "audience_{$locale}");
            }
            if (count($features) > self::MAX_FEATURES) {
                throw RuleViolation::invalid(sprintf('A tier lists at most %d features.', self::MAX_FEATURES), "features_{$locale}");
            }
            foreach ($features as $feature) {
                if (mb_strlen($feature) > self::MAX_FEATURE) {
                    throw RuleViolation::invalid(sprintf('Each feature may not exceed %d characters.', self::MAX_FEATURE), "features_{$locale}");
                }
            }

            $copy[$locale] = ['band' => $band, 'audience' => $audience, 'features' => $features];
        }

        return new self($copy);
    }

    public static function empty(): self
    {
        return self::fromArray([]);
    }

    public function isEmpty(): bool
    {
        foreach ($this->copy as $row) {
            if ($row['band'] !== null || $row['audience'] !== null || $row['features'] !== []) {
                return false;
            }
        }

        return true;
    }

    public function band(string $locale): ?string
    {
        return $this->pick($locale, 'band');
    }

    public function audience(string $locale): ?string
    {
        return $this->pick($locale, 'audience');
    }

    /** @return list<string> */
    public function features(string $locale): array
    {
        return $this->pick($locale, 'features') ?? [];
    }

    /** The raw value for one locale, without fallback (admin form pre-fill). */
    public function raw(string $locale, string $field): mixed
    {
        return $this->copy[$locale][$field] ?? null;
    }

    /** @return array<string, array{band: ?string, audience: ?string, features: list<string>}> */
    public function toArray(): array
    {
        return $this->copy;
    }

    private function pick(string $locale, string $field): mixed
    {
        $order = $locale === 'en' ? ['en', 'fr'] : ['fr', 'en'];
        foreach ($order as $l) {
            $value = $this->copy[$l][$field] ?? null;
            if ($value !== null && $value !== []) {
                return $value;
            }
        }

        return null;
    }

    private static function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
