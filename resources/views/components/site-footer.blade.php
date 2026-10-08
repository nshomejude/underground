@php
    $siteSetting = app(\Domain\Content\Repositories\SiteSettingRepository::class)->current();
    $socials = \App\View\SocialLinks::from($siteSetting->socialLinks ?? []);
    $org = config('seo.organization');
    $url = static fn (string $name): ?string => \App\View\PublicNavigation::url($name);

    // Footer columns: each link resolves to a registered route or is dropped.
    $groups = [
        'about' => ['who' => 'about', 'executive' => 'team', 'partners' => 'partners', 'collaboration' => 'collaboration', 'careers' => 'careers'],
        'membership' => ['why_join' => 'membership.index', 'cards' => 'membership.cards', 'track' => 'membership.track', 'benefits' => 'benefits.index', 'companies' => 'network.index'],
        'programmes' => ['capabilities' => 'capabilities.index', 'sectors' => 'sectors.index', 'engagement' => 'engagement-models.index', 'projects' => 'projects', 'impact' => 'portfolio', 'investments' => 'investments.index'],
        'news' => ['insights' => 'insights.index', 'events' => 'events', 'global_reach' => 'global-reach', 'transparency' => 'transparency', 'petitions' => 'petitions.index', 'developers' => 'developers'],
    ];
@endphp

<footer class="fx fx-footer fx-on-dark">
    <div class="fx-footer__rule" aria-hidden="true"></div>
    <div class="fx-container fx-footer__grid">
        <div class="fx-footer__brand">
            <a href="{{ url('/') }}" class="fx-brand fx-brand--on-dark" aria-label="{{ __('shell.home_link') }}">
                <img src="{{ asset('images/brand/fecapme-emblem-128.png') }}" alt="" width="72" height="72" class="fx-brand__emblem" loading="lazy">
                <span class="fx-brand__text">
                    <span class="fx-brand__name">FECAPME</span>
                    <span class="fx-brand__federation">{{ __('shell.federation_short') }}</span>
                </span>
            </a>
            <p class="fx-footer__about">{{ __('shell.footer.about') }}</p>
            <x-seal :size="72" class="fx-footer__seal" />
            @if ($socials)
                <ul class="fx-footer__socials" role="list" aria-label="{{ __('shell.socials') }}">
                    @foreach ($socials as $social)
                        <li><a href="{{ $social['url'] }}" rel="noopener" target="_blank" aria-label="{{ $social['label'] }}"><x-icon :name="$social['icon']" class="fx-icon" /></a></li>
                    @endforeach
                </ul>
            @endif
        </div>

        @foreach ($groups as $group => $links)
            <nav class="fx-footer__col" aria-label="{{ __('shell.nav.'.$group) }}">
                <h2 class="fx-footer__title">{{ __('shell.nav.'.$group) }}</h2>
                <ul role="list">
                    @foreach ($links as $key => $route)
                        @if ($href = $url($route))
                            <li><a href="{{ $href }}">{{ __('shell.links.'.$key) }}</a></li>
                        @endif
                    @endforeach
                </ul>
            </nav>
        @endforeach

        <div class="fx-footer__col fx-footer__contact">
            <h2 class="fx-footer__title">{{ __('shell.footer.contact') }}</h2>
            <ul role="list">
                <li><x-icon name="mail" class="fx-icon" /><a href="mailto:{{ $org['email'] }}">{{ $org['email'] }}</a></li>
                <li><x-icon name="phone" class="fx-icon" /><a href="tel:{{ preg_replace('/[^+0-9]/', '', $org['telephone']) }}">{{ $org['telephone'] }}</a></li>
                <li><x-icon name="map-pin" class="fx-icon" /><span>{{ $org['city'] }}</span></li>
            </ul>
            <x-fx.button variant="on-dark" size="sm" icon="message-square" :href="route('contact')">{{ __('shell.footer.newsletter_cta') }}</x-fx.button>
        </div>
    </div>

    <div class="fx-footer__bottom">
        <div class="fx-container fx-footer__bottom-inner">
            <p>&copy; {{ now()->year }} {{ config('app.legal_name') }}. {{ __('shell.footer.rights') }}</p>
            <ul role="list" class="fx-footer__legal">
                <li><a href="{{ route('terms') }}">{{ __('shell.links.terms') }}</a></li>
                <li><a href="{{ route('privacy') }}">{{ __('shell.links.privacy') }}</a></li>
                @if ($siteSetting->footerNote)
                    <li>{{ $siteSetting->footerNote }}</li>
                @endif
                <li>{{ __('shell.footer.powered') }} <a href="https://opesware.com" rel="noopener" target="_blank">opesware.com</a></li>
            </ul>
        </div>
    </div>
</footer>
