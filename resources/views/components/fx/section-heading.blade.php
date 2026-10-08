@props([
    'eyebrow' => null,
    'title' => null,
    'tag' => 'h2',
    'align' => 'left',
    'onDark' => false,
])

<div {{ $attributes->merge(['class' => 'fx-section-heading'.($align === 'center' ? ' fx-section-heading--center' : '').($onDark ? ' fx-section-heading--on-dark' : '')]) }}>
    <div class="fx-section-heading__main">
        @if ($eyebrow)
            <span class="fx-eyebrow">{{ $eyebrow }}</span>
        @endif
        <{{ $tag }} class="fx-h2">{{ $title ?? $slot }}</{{ $tag }}>
    </div>
    @isset($aside)
        <div class="fx-section-heading__aside">{{ $aside }}</div>
    @endisset
</div>
