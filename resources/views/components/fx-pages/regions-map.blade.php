@props(['regions' => []])

@php
    // Schematic Cameroon map: each region is a simplified polygon in (longitude, latitude)
    // with shared vertices, projected equirectangularly. Not a survey-grade boundary.
    $v = [
        'A' => [14.1, 13.05], 'B' => [14.6, 12.4], 'C' => [15.1, 11.8], 'D' => [15.05, 10.9], 'E' => [15.65, 10.15],
        'F' => [13.3, 10.05], 'G' => [13.75, 11.0], 'J' => [15.3, 9.0], 'K' => [15.55, 7.6], 'L' => [13.9, 7.45],
        'M' => [12.2, 8.2], 'N' => [12.6, 9.0], 'P' => [14.7, 6.1], 'Q' => [13.4, 5.95], 'R' => [11.9, 6.2],
        'S' => [11.3, 6.45], 'T' => [11.1, 6.95], 'U' => [10.6, 5.75], 'V' => [9.85, 5.95], 'W' => [9.6, 6.5],
        'X' => [10.1, 6.9], 'Y' => [10.7, 7.05], 'Z' => [11.4, 5.4], 'AA' => [10.95, 5.05], 'AB' => [10.3, 5.0],
        'AC' => [9.95, 5.25], 'AD' => [13.2, 4.9], 'AE' => [12.9, 3.95], 'AF' => [13.3, 3.25], 'AG' => [11.9, 3.15],
        'AH' => [10.7, 3.7], 'AI' => [10.6, 4.4], 'AK' => [14.6, 5.0], 'AL' => [15.1, 3.9], 'AM' => [16.0, 2.8],
        'AN' => [16.2, 2.2], 'AO' => [15.9, 1.75], 'AP' => [14.4, 2.2], 'AQ' => [13.3, 2.2], 'AR' => [11.3, 2.2],
        'AS' => [9.85, 2.35], 'AT' => [9.8, 3.0], 'AU' => [9.9, 3.3], 'AW' => [9.6, 4.2], 'AX' => [9.0, 6.2],
        'AY' => [8.6, 4.9], 'AZ' => [8.75, 4.4], 'BA' => [9.2, 3.95],
    ];
    $shapes = [
        'far-north' => ['A', 'B', 'C', 'D', 'E', 'F', 'G'],
        'north' => ['F', 'E', 'J', 'K', 'L', 'M', 'N'],
        'adamawa' => ['M', 'L', 'K', 'P', 'Q', 'R', 'S', 'T'],
        'northwest' => ['T', 'S', 'U', 'V', 'W', 'X', 'Y'],
        'west' => ['U', 'S', 'R', 'Z', 'AA', 'AB', 'AC', 'V'],
        'centre' => ['R', 'Q', 'AD', 'AE', 'AF', 'AG', 'AH', 'AI', 'AA', 'Z'],
        'east' => ['Q', 'P', 'AK', 'AL', 'AM', 'AN', 'AO', 'AP', 'AQ', 'AF', 'AE', 'AD'],
        'south' => ['AU', 'AH', 'AG', 'AF', 'AQ', 'AR', 'AS', 'AT'],
        'littoral' => ['AU', 'AH', 'AI', 'AA', 'AB', 'AC', 'AW'],
        'southwest' => ['AW', 'AC', 'V', 'W', 'AX', 'AY', 'AZ', 'BA'],
    ];
    $proj = static fn (array $p): array => [round(($p[0] - 8.4) * 60, 1), round((13.2 - $p[1]) * 60, 1)];
@endphp

<svg class="fx-pages-map" viewBox="0 0 490 700" role="img" aria-labelledby="fx-map-title fx-map-desc" xmlns="http://www.w3.org/2000/svg">
    <title id="fx-map-title">{{ __('pages.regions.map_title') }}</title>
    <desc id="fx-map-desc">{{ __('pages.regions.map_desc') }}</desc>
    @foreach ($shapes as $slug => $keys)
        @php
            $pts = array_map(fn ($k) => $proj($v[$k]), $keys);
            $cx = round(array_sum(array_column($pts, 0)) / count($pts), 1);
            $cy = round(array_sum(array_column($pts, 1)) / count($pts), 1);
            $name = __("pages.regions.names.$slug.name");
        @endphp
        <a href="#region-{{ $slug }}" aria-label="{{ $name }}">
            <path d="M{{ implode(' L', array_map(fn ($p) => $p[0].' '.$p[1], $pts)) }} Z" />
            <text x="{{ $cx }}" y="{{ $cy }}" text-anchor="middle">{{ $name }}</text>
        </a>
    @endforeach
</svg>
