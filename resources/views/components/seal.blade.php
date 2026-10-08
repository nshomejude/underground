@props([
    'size' => 96,
    'variant' => 'official',
    'alt' => 'FECAPME seal',
])

@php
    // Variants from the Seal Variants board (02_Seals_and_Brand_System):
    // official (couleurs), black (monochrome), green / red / blue (encres),
    // gold (cérémonie), embossed (embossée). Legacy names keep working.
    $legacy = ['platinum' => 'embossed', 'ink' => 'black', 'mono' => 'black'];
    $variant = $legacy[$variant] ?? $variant;
    $variant = in_array($variant, ['official', 'gold', 'black', 'green', 'red', 'blue', 'embossed'], true) ? $variant : 'official';

    // Size presets from the Applications & Sizing board, 96 dpi:
    // sm = petit format 30 mm, md = standard 38 mm (letters), lg = grand format 50 mm.
    $presets = ['xs' => 48, 'sm' => 113, 'md' => 144, 'lg' => 189, 'xl' => 256];
    $px = is_numeric($size) ? (int) $size : ($presets[$size] ?? 96);

    $src = fn (int $w) => asset("images/brand/seal-variants/fecapme-seal-{$variant}-{$w}.png");
    $base = $px <= 128 ? 128 : ($px <= 256 ? 256 : 512);
    $hi = min(512, $base * 2);
@endphp

{{-- The FECAPME official seal. PNG (1x/2x) so it renders identically in the
     browser, in print and in documents; fixed width/height so it never distorts. --}}
<img
    src="{{ $src($base) }}"
    srcset="{{ $src($base) }} 1x, {{ $src($hi) }} 2x"
    width="{{ $px }}"
    height="{{ $px }}"
    alt="{{ $alt }}"
    decoding="async"
    data-seal-variant="{{ $variant }}"
    {{ $attributes->merge(['class' => 'fx-seal inline-block shrink-0']) }}
    style="width:{{ $px }}px;height:{{ $px }}px"
>
