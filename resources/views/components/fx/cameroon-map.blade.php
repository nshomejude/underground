@props([
    // region slug (config/companies.php regions) => numeric value
    'values' => [],
    // optional region slug => display label (defaults: admin.regions.* then config)
    'labels' => [],
    'title' => 'Cameroun',
    'description' => null,
    // optional region slug => URL, makes regions links
    'links' => [],
    'unit' => '',
])

@php
    $map = require resource_path('data/cameroon-regions.php');
    $max = max(1, ...array_map('intval', array_values($values ?: [0])));
    $label = static fn (string $slug): string => $labels[$slug]
        ?? (\Illuminate\Support\Facades\Lang::has("admin.regions.$slug") ? __("admin.regions.$slug") : (string) (config("companies.regions.$slug") ?? $slug));
    // Choropleth on the JSON map_tokens: no-data, default, active, selected.
    $fill = static function ($v) use ($max): string {
        $v = (int) $v;
        if ($v <= 0) {
            return 'var(--fx-map-tokens-region-no-data, #ECEDEA)';
        }
        $r = $v / $max;

        return match (true) {
            $r > 0.66 => 'var(--fx-map-tokens-region-selected, #003726)',
            $r > 0.33 => 'var(--fx-map-tokens-region-active, #235F47)',
            default => 'var(--fx-map-tokens-region-default, #B8D0C3)',
        };
    };
    $id = 'fx-cmr-'.substr(md5(json_encode($values).$title), 0, 6);
@endphp

@once
    <style>
        .fx-cmr-map { width: 100%; height: auto; }
        .fx-cmr-map__region { stroke: var(--fx-map-tokens-border, #fff); stroke-width: 0.8; stroke-linejoin: round; transition: fill .15s, opacity .15s; outline: none; }
        .fx-cmr-map a:hover .fx-cmr-map__region, .fx-cmr-map__region:hover { opacity: .82; }
        .fx-cmr-map a:focus-visible .fx-cmr-map__region, .fx-cmr-map__region:focus-visible { stroke: var(--fx-map-tokens-region-highlight, #CD911A); stroke-width: 2.4; }
        @media (prefers-reduced-motion: reduce) { .fx-cmr-map__region { transition: none; } }
    </style>
@endonce

<svg viewBox="{{ $map['viewBox'] }}" {{ $attributes->merge(['class' => 'fx-cmr-map']) }} role="img" aria-labelledby="{{ $id }}-t {{ $id }}-d">
    <title id="{{ $id }}-t">{{ $title }}</title>
    <desc id="{{ $id }}-d">{{ $description ?? collect($map['paths'])->keys()->map(fn ($s) => $label($s).' : '.($values[$s] ?? 0).($unit !== '' ? ' '.$unit : ''))->implode(', ') }}</desc>
    @foreach ($map['paths'] as $slug => $d)
        @php($text = $label($slug).' : '.number_format((int) ($values[$slug] ?? 0), 0, ',', ' ').($unit !== '' ? ' '.$unit : ''))
        @if (isset($links[$slug]))
            <a href="{{ $links[$slug] }}" aria-label="{{ $text }}">
                <path d="{{ $d }}" class="fx-cmr-map__region" fill="{{ $fill($values[$slug] ?? 0) }}" data-region="{{ $slug }}"><title>{{ $text }}</title></path>
            </a>
        @else
            <path d="{{ $d }}" class="fx-cmr-map__region" fill="{{ $fill($values[$slug] ?? 0) }}" data-region="{{ $slug }}" tabindex="0" role="img" aria-label="{{ $text }}"><title>{{ $text }}</title></path>
        @endif
    @endforeach
</svg>
