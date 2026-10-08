<?php

declare(strict_types=1);

namespace Application\Content\Queries;

use App\Support\Format;
use Domain\Content\PublicStatistics\PublicStatisticRepository;
use Domain\Content\PublicStatistics\StatisticCatalog;

/**
 * Resolves the public marketing figures. Per figure: "live" counts real data
 * (active member companies, regions with members, sectors, programmes, active
 * partners); "manual" shows the admin-entered value. With no stored setting a
 * figure defaults to live where possible. When a live count is zero or a manual
 * value is empty, the editorial figure in config('fecapme.stats') /
 * config('digital_services') is the fallback. Resolved once per request.
 */
final class PublicStatistics
{
    /** @var array<string, array{key: string, value: string, icon: string, mode: string, as_of: ?string, live: ?int}>|null */
    private ?array $resolved = null;

    public function __construct(private readonly PublicStatisticRepository $repository) {}

    /** @return array<string, array{key: string, value: string, icon: string, mode: string, as_of: ?string, live: ?int}> */
    public function all(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $settings = $this->repository->settings();
        $out = [];
        foreach (array_keys(StatisticCatalog::KEYS) as $key) {
            $setting = $settings[$key] ?? null;
            $mode = $setting['mode'] ?? StatisticCatalog::defaultMode($key);
            if ($mode === StatisticCatalog::MODE_LIVE && ! StatisticCatalog::hasLiveSource($key)) {
                $mode = StatisticCatalog::MODE_MANUAL;
            }
            $live = StatisticCatalog::hasLiveSource($key) ? $this->repository->liveCount($key) : null;

            $value = match (true) {
                $mode === StatisticCatalog::MODE_LIVE && ($live ?? 0) > 0 => Format::number((int) $live),
                $mode === StatisticCatalog::MODE_MANUAL && trim((string) ($setting['value'] ?? '')) !== '' => trim((string) $setting['value']),
                default => $this->fallback($key),
            };

            $out[$key] = [
                'key' => $key,
                'value' => $value,
                'icon' => StatisticCatalog::icon($key),
                'mode' => $mode,
                'as_of' => $mode === StatisticCatalog::MODE_MANUAL ? ($setting['as_of'] ?? null) : null,
                'live' => $live,
            ];
        }

        return $this->resolved = $out;
    }

    public function value(string $key): string
    {
        return $this->all()[$key]['value'] ?? '';
    }

    /**
     * The homepage / About strip, in the shape of config('fecapme.stats'); figures with no value are dropped.
     *
     * @return list<array{key: string, value: string, icon: string, label: string}>
     */
    public function homepage(): array
    {
        $out = [];
        foreach (StatisticCatalog::HOMEPAGE as $key) {
            $stat = $this->all()[$key];
            if ($stat['value'] !== '') {
                $out[] = ['key' => $key, 'value' => $stat['value'], 'icon' => $stat['icon'], 'label' => __('home.stats.'.$key)];
            }
        }

        return $out;
    }

    public function forget(): void
    {
        $this->resolved = null;
    }

    private function fallback(string $key): string
    {
        foreach ((array) config('fecapme.stats', []) as $stat) {
            if (($stat['key'] ?? null) === $key) {
                return (string) $stat['value'];
            }
        }

        return (string) config('digital_services.'.$key, '');
    }
}
