<section class="fx-home-hero" aria-labelledby="fx-home-hero-title">
    <img class="fx-home-hero__photo" src="{{ asset('images/fx/home/hero-reunification.webp') }}" alt="{{ __('home.hero.photo_alt') }}" width="836" height="421" fetchpriority="high" decoding="async">
    <span class="fx-home-hero__pattern" aria-hidden="true"></span>

    <div class="fx-home-container fx-home-hero__inner">
        <div class="fx-home-hero__copy">
            <p class="fx-home-eyebrow fx-home-eyebrow--light">{{ __('home.hero.eyebrow') }}</p>
            <h1 id="fx-home-hero-title" class="fx-home-hero__title">
                {{ __('home.hero.line1') }}
                <span>{{ __('home.hero.line2') }}</span>
            </h1>
            <p class="fx-home-hero__body">{{ __('home.hero.body') }}</p>

            <div class="fx-home-hero__actions">
                <a href="{{ $links['join'] }}" class="fx-home-btn fx-home-btn--cta">
                    <x-home.icon name="user-plus" />
                    {{ __('home.hero.join') }}
                    <x-home.icon name="arrow-right" />
                </a>
                <a href="{{ $links['directory'] }}" class="fx-home-btn fx-home-btn--ghost">
                    <x-home.icon name="building" />
                    {{ __('home.hero.explore') }}
                </a>
                <a href="{{ $links['verify'] }}" class="fx-home-btn fx-home-btn--ivory">
                    <x-home.icon name="shield-check" />
                    {{ __('home.hero.verify') }}
                </a>
            </div>
        </div>

        <p class="fx-home-hero__caption">
            <strong>{{ __('home.hero.photo_title') }}</strong>
            {{ __('home.hero.photo_place') }}
        </p>
    </div>
</section>
