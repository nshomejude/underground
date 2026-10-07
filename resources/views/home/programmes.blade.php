@php
    $programmes = [
        ['prog-digitalisation.webp', 'monitor'],
        ['prog-comptabilite.webp', 'calculator'],
        ['prog-capacites.webp', 'users'],
        ['prog-entrepreneuriat.webp', 'award'],
        ['prog-marches.webp', 'trending-up'],
        ['prog-femmes-jeunes.webp', 'network'],
    ];
@endphp

<section class="fx-home-section fx-home-programmes" aria-labelledby="fx-home-programmes-title">
    <div class="fx-home-container">
        @include('home._heading', [
            'id' => 'fx-home-programmes-title',
            'eyebrow' => __('home.programmes.eyebrow'),
            'title' => __('home.programmes.title'),
            'intro' => __('home.programmes.intro'),
            'cta' => __('home.programmes.cta'),
            'href' => $links['programmes'],
        ])

        <ul class="fx-home-programmes__grid" role="list">
            @foreach (__('home.programmes.items') as $i => $programme)
                <li>
                    <a href="{{ $links['programmes'] }}" class="fx-home-programme">
                        <img src="{{ asset('images/fx/home/'.$programmes[$i][0]) }}" alt="" width="149" height="65" loading="lazy" decoding="async">
                        <span class="fx-home-programme__icon"><x-home.icon :name="$programmes[$i][1]" /></span>
                        <span class="fx-home-programme__title">{{ $programme }}</span>
                        <x-home.icon name="arrow-right" class="fx-home-programme__arrow" />
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</section>
