@props([
    'eyebrow' => null,
    'title',
    'lead' => null,
    'crumbs' => [],
    'image' => null,
    'imageAlt' => '',
    'caption' => null,
    'captionPlace' => null,
])

<section class="fx-pages-hero" aria-labelledby="fx-pages-title">
    <div class="fx-pages-container fx-pages-hero__inner">
        <div>
            @if ($crumbs)
                <nav aria-label="{{ __('pages.common.breadcrumb') }}">
                    <ol class="fx-pages-crumbs">
                        <li><a href="{{ url('/') }}">{{ __('pages.common.home') }}</a></li>
                        @foreach ($crumbs as $label => $href)
                            <li>@if ($href)<a href="{{ $href }}">{{ $label }}</a>@else<span aria-current="page">{{ $label }}</span>@endif</li>
                        @endforeach
                    </ol>
                </nav>
            @endif
            @if ($eyebrow)
                <span class="fx-pages-eyebrow">{{ $eyebrow }}</span>
            @endif
            <h1 id="fx-pages-title" class="fx-pages-hero__title">{{ $title }}</h1>
            @if ($lead)
                <p class="fx-pages-hero__lead">{{ $lead }}</p>
            @endif
            @isset($actions)
                <div class="fx-pages-hero__actions">{{ $actions }}</div>
            @endisset
            {{ $slot }}
        </div>
        @if ($image)
            <figure class="fx-pages-photo">
                <img src="{{ asset($image) }}" alt="{{ $imageAlt }}" width="928" height="548" loading="eager">
                @if ($caption)
                    <figcaption>{{ $caption }}@if ($captionPlace)<span>{{ $captionPlace }}</span>@endif</figcaption>
                @endif
            </figure>
        @endif
    </div>
</section>
