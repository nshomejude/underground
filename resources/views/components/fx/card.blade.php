@props([
    'href' => null,
    'title' => null,
    'variant' => null,
    'tag' => 'div',
])

@php
    $classes = 'fx-card'.($variant ? ' fx-card--'.implode(' fx-card--', (array) $variant) : '');
    $element = $href ? 'a' : $tag;
@endphp

<{{ $element }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => $classes]) }}>
    @isset($header){{ $header }}@endisset
    @if ($title)
        <h3 class="fx-card__title">{{ $title }}</h3>
    @endif
    @if (trim((string) $slot) !== '')
        <div class="fx-card__body">{{ $slot }}</div>
    @endif
    @isset($footer)
        <div class="fx-card__footer">{{ $footer }}</div>
    @endisset
</{{ $element }}>
