@php
    $services = collect(config('digital_services.services', []))
        ->filter(fn (array $s) => \Illuminate\Support\Facades\Route::has($s['route']))
        ->map(fn (array $s) => $s + ['url' => route($s['route'])])
        ->values();
    $categories = collect(config('digital_services.categories', []))
        ->filter(fn (string $c) => $services->contains('category', $c));
    $catIcons = ['all' => 'users', 'adhesion' => 'user-plus', 'annuaire' => 'book-open', 'formations' => 'graduation-cap', 'financement' => 'coins', 'conseil' => 'message-circle', 'evenements' => 'calendar'];
    $members = collect(config('fecapme.stats', []))->firstWhere('key', 'members')['value'] ?? null;
@endphp
<x-layout :title="__('programmes.services.title')" :description="__('programmes.services.meta')">
    @vite('resources/css/fx/programmes.css')
    <div class="fx fx-prog fx-svc">
        <section class="fx-prog-hero fx-svc-hero fx-on-dark">
            <img class="fx-prog-hero__photo" src="{{ asset('images/fx/programmes/services-hero.webp') }}" alt="" width="596" height="372">
            <div class="fx-prog-hero__inner">
                <nav class="fx-prog-crumbs" aria-label="{{ __('programmes.breadcrumb') }}">
                    <ol>
                        <li><a href="{{ route('home') }}">{{ __('programmes.home') }}</a></li>
                        <li aria-current="page">{{ __('programmes.services.title') }}</li>
                    </ol>
                </nav>
                <h1 class="fx-svc-hero__title">{{ __('programmes.services.title') }}</h1>
                <p class="fx-svc-hero__subtitle">{{ __('programmes.services.subtitle') }}</p>
                <p class="fx-prog-hero__lead">{{ __('programmes.services.lead') }}</p>
            </div>
        </section>

        <div class="fx-prog-wrap" id="services">
            <div class="fx-prog-tabs fx-svc-filters" role="toolbar" aria-label="{{ __('programmes.services.filter_label') }}" data-svc-filters>
                <ul>
                    <li><button type="button" data-filter="all" aria-pressed="true"><x-icon :name="$catIcons['all']" />{{ __('programmes.services.categories.all') }}</button></li>
                    @foreach ($categories as $c)
                        <li><button type="button" data-filter="{{ $c }}" aria-pressed="false"><x-icon :name="$catIcons[$c] ?? 'layers'" />{{ __('programmes.services.categories.'.$c) }}</button></li>
                    @endforeach
                </ul>
            </div>

            <ul class="fx-svc-grid" data-svc-grid aria-live="polite">
                @foreach ($services as $s)
                    <li class="fx-svc-card" data-category="{{ $s['category'] }}">
                        <span class="fx-svc-card__icon fx-svc-card__icon--{{ $s['tone'] }}" aria-hidden="true"><x-icon :name="$s['icon']" /></span>
                        <h2>{{ __('programmes.services.items.'.$s['key'].'.title') }}</h2>
                        <p>{{ __('programmes.services.items.'.$s['key'].'.text') }}</p>
                        <x-fx.button variant="primary" :href="$s['url']" iconRight="arrow-right" block>
                            {{ __('programmes.services.access') }}<span class="fx-sr-only"> : {{ __('programmes.services.items.'.$s['key'].'.title') }}</span>
                        </x-fx.button>
                    </li>
                @endforeach
            </ul>
            <p class="fx-prog-muted fx-svc-empty" data-svc-empty hidden>{{ __('programmes.services.empty') }}</p>
        </div>

        <section class="fx-svc-cta">
            <img class="fx-svc-cta__photo" src="{{ asset('images/fx/programmes/services-cta-person.webp') }}" alt="" width="380" height="356" loading="lazy">
            <div class="fx-svc-cta__body">
                <div class="fx-svc-cta__top">
                    <div>
                        <p class="fx-svc-cta__eyebrow">{{ __('programmes.services.cta_eyebrow') }}</p>
                        <h2>{{ __('programmes.services.cta_title') }}</h2>
                        <p>{{ __('programmes.services.cta_text') }}</p>
                    </div>
                    <div class="fx-svc-cta__actions">
                        <x-fx.button variant="gold" :href="route('membership.index')" iconRight="arrow-right">{{ __('programmes.services.become_member') }}</x-fx.button>
                        <a class="fx-svc-cta__link" href="#services"><x-icon name="chevron-right" />{{ __('programmes.services.discover') }} <x-icon name="arrow-right" /></a>
                    </div>
                </div>
                <dl class="fx-svc-stats">
                    @if ($members)
                        <div><x-icon name="users" /><dt>{{ __('programmes.services.stat_members') }}</dt><dd>{{ $members }}</dd></div>
                    @endif
                    <div><x-icon name="layers" /><dt>{{ __('programmes.services.stat_services') }}</dt><dd data-testid="services-count">{{ $services->count() }}</dd></div>
                    <div><x-icon name="shield-check" /><dt>{{ __('programmes.services.stat_satisfaction') }}</dt><dd>{{ config('digital_services.satisfaction') }}</dd></div>
                    <div><x-icon name="lock" /><dt>{{ __('programmes.services.stat_secure') }}</dt><dd>{{ config('digital_services.secure') }}</dd></div>
                </dl>
            </div>
        </section>
    </div>
    <script>
        (function () {
            var bar = document.querySelector('[data-svc-filters]');
            if (!bar) return;
            var cards = document.querySelectorAll('[data-svc-grid] > li');
            var empty = document.querySelector('[data-svc-empty]');
            bar.addEventListener('click', function (e) {
                var btn = e.target.closest('button[data-filter]');
                if (!btn) return;
                var f = btn.getAttribute('data-filter'), shown = 0;
                bar.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'); });
                cards.forEach(function (c) {
                    var on = f === 'all' || c.getAttribute('data-category') === f;
                    c.hidden = !on; if (on) shown++;
                });
                empty.hidden = shown > 0;
            });
        })();
    </script>
</x-layout>
