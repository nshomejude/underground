<?php

declare(strict_types=1);

namespace Application\Analytics;

use Illuminate\Support\Str;

/** Places a member in a Cameroon region from their profile city and country. */
final class Regions
{
    public const OUTSIDE = 'Outside Cameroon';

    public const UNKNOWN = 'Unknown';

    /** @var array<string, string>|null city => region */
    private ?array $index = null;

    public function of(?string $city, ?string $country): string
    {
        $country = $country === null ? '' : Str::lower(Str::ascii(trim($country)));

        if ($country !== '' && ! in_array($country, ['cameroon', 'cameroun', 'cm'], true)) {
            return self::OUTSIDE;
        }

        $key = Str::lower(Str::ascii(trim((string) $city)));
        $key = str_replace(' ', '-', $key);

        return $this->index()[$key] ?? self::UNKNOWN;
    }

    /** @return list<string> the ten regions, in display order */
    public static function all(): array
    {
        return array_keys((array) config('analytics.cameroon_regions', []));
    }

    /** @return array<string, string> */
    private function index(): array
    {
        if ($this->index === null) {
            $this->index = [];
            foreach ((array) config('analytics.cameroon_regions', []) as $region => $cities) {
                foreach ($cities as $city) {
                    $this->index[$city] = $region;
                }
            }
        }

        return $this->index;
    }
}
