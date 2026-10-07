@props(['icon' => null, 'title', 'text' => null, 'href' => null, 'meta' => null, 'gold' => false, 'center' => false, 'link' => null, 'level' => 'h3'])

@php($tag = $href ? 'a' : 'div')
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class(['fx-pages-card', 'fx-pages-card--center' => $center]) }}>
    @if ($icon)
        <span @class(['fx-pages-card__icon', 'fx-pages-card__icon--gold' => $gold]) aria-hidden="true"><x-icon :name="$icon" /></span>
    @endif
    @if ($meta)
        <span class="fx-pages-card__meta">{{ $meta }}</span>
    @endif
    <{{ $level }} class="fx-pages-card__title">{{ $title }}</{{ $level }}>
    @if ($text)
        <p class="fx-pages-card__text">{{ $text }}</p>
    @endif
    {{ $slot }}
    @if ($href && $link)
        <span class="fx-pages-card__link">{{ $link }} &rarr;</span>
    @endif
</{{ $tag }}>
