@props([
    'series', // array<string, array<string, int>> name => [Y-m-d => value]
    'label' => 'Chart',
    'height' => 160,
    'cumulative' => false, // legend shows the latest value instead of the period total
])

@php
    // Server-rendered SVG: no chart library, no CDN. Up to four series share one y-scale.
    $tones = ['text-gold', 'text-info', 'text-success', 'text-warning'];
    $w = 640; $h = (int) $height; $padL = 40; $padB = 22; $padT = 8; $padR = 8;
    $names = array_keys($series);
    $dates = array_keys(reset($series) ?: []);
    $n = count($dates);
    $max = 1;
    foreach ($series as $points) { $max = max($max, ...array_values($points ?: [0])); }
    $x = fn (int $i) => $padL + ($n <= 1 ? 0 : $i * ($w - $padL - $padR) / ($n - 1));
    $y = fn (int|float $v) => $padT + ($h - $padT - $padB) * (1 - $v / $max);
@endphp

<figure class="flex flex-col gap-2">
    <svg viewBox="0 0 {{ $w }} {{ $h }}" class="h-auto w-full" role="img" aria-label="{{ $label }}">
        <line x1="{{ $padL }}" y1="{{ $y(0) }}" x2="{{ $w - $padR }}" y2="{{ $y(0) }}" class="text-hairline" stroke="currentColor" stroke-width="1" />
        <line x1="{{ $padL }}" y1="{{ $y($max) }}" x2="{{ $w - $padR }}" y2="{{ $y($max) }}" class="text-hairline" stroke="currentColor" stroke-dasharray="3 4" stroke-width="1" />
        <text x="{{ $padL - 6 }}" y="{{ $y($max) + 4 }}" text-anchor="end" class="fill-current text-muted" font-size="10">{{ number_format($max) }}</text>
        <text x="{{ $padL - 6 }}" y="{{ $y(0) + 4 }}" text-anchor="end" class="fill-current text-muted" font-size="10">0</text>
        @if ($n > 0)
            <text x="{{ $padL }}" y="{{ $h - 6 }}" class="fill-current text-muted" font-size="10">{{ $dates[0] }}</text>
            <text x="{{ $w - $padR }}" y="{{ $h - 6 }}" text-anchor="end" class="fill-current text-muted" font-size="10">{{ $dates[$n - 1] }}</text>
        @endif
        @foreach ($names as $s => $name)
            @php
                $pts = [];
                foreach (array_values($series[$name]) as $i => $v) { $pts[] = sprintf('%.1f,%.1f', $x($i), $y($v)); }
            @endphp
            <polyline points="{{ implode(' ', $pts) }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" class="{{ $tones[$s % 4] }}">
                <title>{{ str_replace('_', ' ', $name) }}</title>
            </polyline>
        @endforeach
    </svg>
    <figcaption class="flex flex-wrap gap-4 text-[12px] text-muted">
        @foreach ($names as $s => $name)
            <span class="inline-flex items-center gap-1.5"><span class="inline-block h-0.5 w-4 bg-current {{ $tones[$s % 4] }}"></span>{{ ucfirst(str_replace('_', ' ', $name)) }} ({{ $cumulative ? 'latest '.number_format((int) end($series[$name])) : 'total '.number_format(array_sum($series[$name])) }})</span>
        @endforeach
    </figcaption>
</figure>
