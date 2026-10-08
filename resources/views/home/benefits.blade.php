@php
    $benefitIcons = ['shield-check', 'award', 'id-card', 'monitor', 'graduation-cap', 'network', 'trending-up', 'clipboard-check', 'calendar', 'percent'];
@endphp

<section class="fx-home-section fx-home-benefits" aria-labelledby="fx-home-benefits-title">
    <div class="fx-home-container">
        @include('home._heading', [
            'id' => 'fx-home-benefits-title',
            'eyebrow' => __('home.benefits.eyebrow'),
            'title' => __('home.benefits.title'),
            'intro' => __('home.benefits.intro'),
            'cta' => __('home.benefits.cta'),
            'href' => $links['benefits'],
        ])

        <ul class="fx-home-benefits__grid" role="list">
            @foreach (__('home.benefits.items') as $i => $benefit)
                <li class="fx-home-benefit">
                    <x-home.icon :name="$benefitIcons[$i]" />
                    <span>{{ $benefit }}</span>
                </li>
            @endforeach
        </ul>
    </div>
</section>
