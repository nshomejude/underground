@php
    $nav = \App\View\PublicNavigation::primary();
    $utility = \App\View\PublicNavigation::utility();
    $siteSetting = app(\Domain\Content\Repositories\SiteSettingRepository::class)->current();
    $socials = \App\View\SocialLinks::from($siteSetting->socialLinks ?? []);
    $searchAction = \App\View\PublicNavigation::url('search') ?? \App\View\PublicNavigation::url('network.index') ?? route('insights.index');
    $verifyHref = \App\View\PublicNavigation::url('membership.track') ?? route('membership.index');
    $joinHref = route('membership.index');
    $locale = app()->getLocale();
@endphp

    {{-- Utility bar --}}
    <div class="fx fx-topbar fx-on-dark">
        <div class="fx-container fx-topbar__inner">
            <p class="fx-topbar__federation">{{ __('shell.federation') }}</p>

            <nav class="fx-topbar__links" aria-label="{{ __('shell.utility_nav') }}">
                <ul role="list">
                    @foreach ($utility as $link)
                        <li><a href="{{ $link['href'] }}">{{ $link['label'] }}</a></li>
                    @endforeach
                    @auth
                        @if (auth()->user()->is_admin)
                            <li><a href="{{ route('admin.index') }}">{{ __('shell.admin') }}</a></li>
                        @endif
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit">{{ __('shell.logout') }}</button>
                            </form>
                        </li>
                    @endauth
                </ul>
            </nav>

            <x-fx.shell.language-switch class="fx-topbar__lang" />

            @if ($socials)
                <ul class="fx-topbar__socials" role="list" aria-label="{{ __('shell.socials') }}">
                    @foreach ($socials as $social)
                        <li>
                            <a href="{{ $social['url'] }}" rel="noopener" target="_blank" aria-label="{{ $social['label'] }}">
                                <x-icon :name="$social['icon']" class="fx-icon" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif

            <a href="#fx-search" class="fx-topbar__search" aria-label="{{ __('shell.search_label') }}">
                <x-icon name="search" class="fx-icon" />
            </a>
        </div>
    </div>

    {{-- Main header (sticky; condenses on scroll) --}}
    <header class="fx fx-header" data-fx-header>
        <div class="fx-container fx-header__main">
            <a href="{{ url('/') }}" class="fx-brand" aria-label="{{ __('shell.home_link') }}">
                <picture>
                    <source srcset="{{ asset('images/brand/fecapme-emblem-128.webp') }} 1x, {{ asset('images/brand/fecapme-emblem-256.webp') }} 2x" type="image/webp">
                    <img src="{{ asset('images/brand/fecapme-emblem-128.png') }}" alt="" width="80" height="80" class="fx-brand__emblem">
                </picture>
                <span class="fx-brand__text">
                    <span class="fx-brand__name">FECAPME</span>
                    <span class="fx-brand__federation">{{ __('shell.federation_short') }}</span>
                </span>
            </a>

            <form class="fx-search" id="fx-search" method="GET" action="{{ $searchAction }}" role="search">
                <label for="fx-search-q" class="fx-sr-only">{{ __('shell.search_label') }}</label>
                <x-icon name="search" class="fx-icon fx-search__glyph" />
                <input id="fx-search-q" type="search" name="q" maxlength="100" placeholder="{{ __('shell.search_placeholder') }}" autocomplete="off">
                <button type="submit" aria-label="{{ __('shell.search_submit') }}">
                    <x-icon name="search" class="fx-icon" />
                </button>
            </form>

            <div class="fx-header__actions">
                <a href="{{ $searchAction }}" class="fx-header__search-btn" aria-label="{{ __('shell.search_label') }}">
                    <x-icon name="search" class="fx-icon" />
                </a>
                <x-fx.button variant="outline-gold" icon="shield-check" :href="$verifyHref" class="fx-header__verify">
                    <span class="fx-header__label-long">{{ __('shell.verify') }}</span><span class="fx-header__label-short">{{ __('shell.verify_short') }}</span>
                </x-fx.button>
                <x-fx.button variant="cta" icon="user-plus" :href="$joinHref" class="fx-header__join">
                    {{ __('shell.join') }}
                </x-fx.button>
                <button
                    type="button"
                    class="fx-burger"
                    data-drawer-toggle="mobile-drawer"
                    aria-label="{{ __('shell.menu_open') }}"
                    aria-expanded="false"
                    aria-controls="mobile-drawer"
                >
                    <x-icon name="menu" class="fx-icon" />
                </button>
            </div>
        </div>

        <nav class="fx-nav" aria-label="{{ __('shell.primary_nav') }}" data-fx-nav>
            <ul class="fx-container fx-nav__list" role="list">
                @foreach ($nav as $item)
                    <li class="fx-nav__item {{ $item['columns'] ? 'has-mega' : '' }} {{ $item['active'] ? 'is-active' : '' }}" data-fx-nav-item>
                        <a href="{{ $item['href'] }}" class="fx-nav__link" @if ($item['active']) aria-current="page" @endif>
                            @if ($item['key'] === 'home')<x-icon name="home" class="fx-icon fx-nav__home" />@endif
                            {{ $item['label'] }}
                        </a>
                        @if ($item['columns'])
                            <button type="button" class="fx-nav__toggle" aria-expanded="false" aria-controls="fx-mega-{{ $item['key'] }}" aria-label="{{ __('shell.submenu_toggle', ['label' => $item['label']]) }}" data-fx-mega-toggle>
                                <x-icon name="chevron-down" class="fx-icon" />
                            </button>
                            <div class="fx-mega" id="fx-mega-{{ $item['key'] }}" data-fx-mega>
                                <div class="fx-mega__panel fx-mega__panel--{{ count($item['columns']) }}">
                                    @foreach ($item['columns'] as $column)
                                        <div class="fx-mega__col">
                                            @if ($column['title'])
                                                <p class="fx-mega__title">{{ $column['title'] }}</p>
                                            @endif
                                            @if ($column['links'])
                                                <ul role="list" class="fx-mega__links">
                                                    @foreach ($column['links'] as $link)
                                                        <li>
                                                            <a href="{{ $link['href'] }}">
                                                                <x-icon :name="$link['icon']" class="fx-icon" />
                                                                {{ $link['label'] }}
                                                            </a>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            @endif
                                            @if ($column['feature'])
                                                <a href="{{ $column['feature']['href'] }}" class="fx-mega__feature">
                                                    <img src="{{ $column['feature']['image'] }}" alt="" loading="lazy">
                                                    <span class="fx-mega__feature-text">
                                                        <strong>{{ $column['feature']['title'] }}</strong>
                                                        <span>{{ $column['feature']['caption'] }}</span>
                                                    </span>
                                                    <x-icon name="chevron-right" class="fx-icon" />
                                                </a>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </nav>
    </header>

<x-mobile-drawer :nav="$nav" :utility="$utility" :socials="$socials" :verify-href="$verifyHref" :join-href="$joinHref" />
