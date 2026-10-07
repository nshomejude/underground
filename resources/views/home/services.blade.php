@php
    $products = [
        ['key' => 'accounting', 'icon' => 'calculator', 'image' => 'service-accounting.webp', 'href' => $links['accounting']],
        ['key' => 'erp', 'icon' => 'layout-grid', 'image' => 'service-business.webp', 'href' => $links['erp']],
        ['key' => 'portal', 'icon' => 'badge-check', 'image' => 'service-myfecapme.webp', 'href' => $links['portal']],
    ];
@endphp

<section class="fx-home-section fx-home-services" aria-labelledby="fx-home-services-title">
    <div class="fx-home-container">
        @include('home._heading', [
            'dark' => true,
            'id' => 'fx-home-services-title',
            'eyebrow' => __('home.services.eyebrow'),
            'title' => __('home.services.title'),
            'intro' => __('home.services.intro'),
            'cta' => __('home.services.cta'),
            'href' => $links['digital'],
        ])

        <ul class="fx-home-services__grid" role="list">
            @foreach ($products as $product)
                <li class="fx-home-product">
                    <img src="{{ asset('images/fx/home/'.$product['image']) }}" alt="" width="110" height="90" loading="lazy" decoding="async">
                    <div class="fx-home-product__body">
                        <h3><x-home.icon :name="$product['icon']" /> {{ __('home.services.'.$product['key'].'.title') }}</h3>
                        <p>{{ __('home.services.'.$product['key'].'.body') }}</p>
                        <a href="{{ $product['href'] }}" class="fx-home-link">
                            {{ __('home.services.more') }}<span class="sr-only"> : {{ __('home.services.'.$product['key'].'.title') }}</span>
                            <x-home.icon name="arrow-right" />
                        </a>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</section>
