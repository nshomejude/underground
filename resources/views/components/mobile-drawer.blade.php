@props([
    'nav' => null,
    'utility' => null,
    'socials' => [],
    'verifyHref' => null,
    'joinHref' => null,
])

@php
    $nav ??= \App\View\PublicNavigation::primary();
    $utility ??= \App\View\PublicNavigation::utility();
    $verifyHref ??= \App\View\PublicNavigation::url('membership.track') ?? route('membership.index');
    $joinHref ??= route('membership.index');
@endphp

<div id="mobile-drawer" data-drawer class="fx fx-drawer hidden" aria-hidden="true">
    <div data-drawer-close class="fx-drawer__scrim"></div>

    <div class="fx-drawer__panel" role="dialog" aria-modal="true" aria-label="{{ __('shell.primary_nav') }}">
        <div class="fx-drawer__head">
            <a href="{{ url('/') }}" class="fx-brand fx-brand--compact" aria-label="{{ __('shell.home_link') }}">
                <img src="{{ asset('images/brand/fecapme-emblem-128.png') }}" alt="" width="56" height="56" class="fx-brand__emblem">
                <span class="fx-brand__text">
                    <span class="fx-brand__name">FECAPME</span>
                    <span class="fx-brand__federation">{{ __('shell.federation_short') }}</span>
                </span>
            </a>
            <button type="button" data-drawer-close class="fx-drawer__close" aria-label="{{ __('shell.menu_close') }}">
                <x-icon name="x" class="fx-icon" />
            </button>
        </div>

        <nav class="fx-drawer__nav" aria-label="{{ __('shell.primary_nav') }}">
            <ul role="list">
                @foreach ($nav as $item)
                    <li @class(['fx-drawer__item', 'is-active' => $item['active']])>
                        @if ($item['columns'])
                            <details @if ($item['active']) open @endif>
                                <summary>
                                    <x-icon :name="$item['icon']" class="fx-icon fx-drawer__icon" />
                                    <span>{{ $item['label'] }}</span>
                                    <x-icon name="chevron-down" class="fx-icon fx-drawer__chev" />
                                </summary>
                                <ul role="list" class="fx-drawer__sub">
                                    <li><a href="{{ $item['href'] }}">{{ $item['label'] }}</a></li>
                                    @foreach ($item['columns'] as $column)
                                        @foreach ($column['links'] as $link)
                                            @continue($link['href'] === $item['href'])
                                            <li><a href="{{ $link['href'] }}">{{ $link['label'] }}</a></li>
                                        @endforeach
                                    @endforeach
                                </ul>
                            </details>
                        @else
                            <a href="{{ $item['href'] }}" class="fx-drawer__link" @if ($item['active']) aria-current="page" @endif>
                                <x-icon :name="$item['icon']" class="fx-icon fx-drawer__icon" />
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="fx-drawer__ctas">
            <x-fx.button variant="cta" icon="user-plus" :href="$joinHref" block>{{ __('shell.join') }}</x-fx.button>
            <x-fx.button variant="outline-gold" icon="shield-check" :href="$verifyHref" block>{{ __('shell.verify') }}</x-fx.button>
        </div>

        <ul class="fx-drawer__utility" role="list">
            @foreach ($utility as $link)
                <li><a href="{{ $link['href'] }}"><x-icon :name="$link['icon']" class="fx-icon" />{{ $link['label'] }}</a></li>
            @endforeach
            @auth
                @if (auth()->user()->is_admin)
                    <li><a href="{{ route('admin.index') }}"><x-icon name="shield-check" class="fx-icon" />{{ __('shell.admin') }}</a></li>
                @endif
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"><x-icon name="log-out" class="fx-icon" />{{ __('shell.logout') }}</button>
                    </form>
                </li>
            @else
                @if (Route::has('register'))
                    <li><a href="{{ route('register') }}"><x-icon name="user-plus" class="fx-icon" />{{ __('shell.links.register') }}</a></li>
                @endif
            @endauth
        </ul>

        <x-fx.shell.language-switch class="fx-drawer__lang" />

        <div class="fx-drawer__socials">
            @foreach ($socials as $social)
                <a href="{{ $social['url'] }}" rel="noopener" target="_blank" aria-label="{{ $social['label'] }}"><x-icon :name="$social['icon']" class="fx-icon" /></a>
            @endforeach
            <span class="fx-flag" role="img" aria-label="{{ __('shell.feature_cameroun') }}"><span></span><span></span><span></span></span>
        </div>

        <figure class="fx-drawer__art">
            <img src="{{ asset('images/fx/shell/mont-cameroun.webp') }}" alt="" loading="lazy">
            <figcaption><strong>{{ __('shell.feature_mont') }}</strong><span>{{ __('shell.feature_cameroun') }}</span></figcaption>
        </figure>
    </div>
</div>
