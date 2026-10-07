{{-- Section heading: gold rule + eyebrow + serif title on the left, intro + outline CTA on the right. --}}
<div class="fx-home-heading {{ ($dark ?? false) ? 'fx-home-heading--dark' : '' }}">
    <div class="fx-home-heading__title">
        <p class="fx-home-eyebrow">{{ $eyebrow }}</p>
        <h2 id="{{ $id }}">{{ $title }}</h2>
    </div>
    <div class="fx-home-heading__aside">
        <p>{{ $intro }}</p>
        @isset($cta)
            <a href="{{ $href }}" class="fx-home-btn {{ ($dark ?? false) ? 'fx-home-btn--gold' : 'fx-home-btn--outline' }}">
                {{ $cta }}
                <x-home.icon name="arrow-right" />
            </a>
        @endisset
    </div>
</div>
