@props([
    'title',
    'eyebrow' => null,
    'lead' => null,
    'breadcrumbs' => [],
    'variant' => 'dark',
])

<header {{ $attributes->merge(['class' => 'fx fx-page-header'.($variant === 'light' ? ' fx-page-header--light' : ' fx-on-dark')]) }}>
    <div class="fx-container fx-page-header__inner">
        <div class="fx-page-header__text">
            @if ($breadcrumbs)
                <x-fx.breadcrumbs :items="$breadcrumbs" />
            @endif
            @if ($eyebrow)
                <span class="fx-eyebrow">{{ $eyebrow }}</span>
            @endif
            <h1 class="fx-page-header__title">{{ $title }}</h1>
            @if ($lead)
                <p class="fx-page-header__lead">{{ $lead }}</p>
            @endif
            {{ $slot }}
        </div>
        @isset($actions)
            <div class="fx-page-header__actions">{{ $actions }}</div>
        @endisset
    </div>
</header>
