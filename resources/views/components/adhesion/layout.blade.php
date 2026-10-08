@props(['title', 'subtitle' => null, 'lead' => null, 'crumb', 'nav' => [], 'description' => null])

{{-- Shared "Adhésion" section layout: green hero band, left sub-navigation with the help card, page body. --}}
<x-fx-pages.shell :title="$title" :description="$description">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite('resources/css/fx/adhesion.css')
    @endif

    <div class="fx-adhesion">
        <section class="fx-adhesion-hero" aria-labelledby="fx-adhesion-title">
            <img class="fx-adhesion-hero__photo" src="{{ asset('images/fx/portal/hero-monument.webp') }}" alt="" width="922" height="336" loading="eager">
            <div class="fx-adhesion-hero__pattern" aria-hidden="true"></div>
            <div class="fx-adhesion-container fx-adhesion-hero__inner">
                <nav aria-label="{{ __('pages.common.breadcrumb') }}">
                    <ol class="fx-adhesion-crumbs">
                        <li><a href="{{ url('/') }}">{{ __('pages.common.home') }}</a></li>
                        <li>@if (Route::has('adhesion.index'))<a href="{{ route('adhesion.index') }}">{{ __('adhesion.section') }}</a>@else{{ __('adhesion.section') }}@endif</li>
                        <li><span aria-current="page">{{ $crumb }}</span></li>
                    </ol>
                </nav>
                <h1 id="fx-adhesion-title" class="fx-adhesion-hero__title">{{ $title }}</h1>
                @if ($subtitle)
                    <p class="fx-adhesion-hero__subtitle">{{ $subtitle }}</p>
                @endif
                @if ($lead)
                    <p class="fx-adhesion-hero__lead">{{ $lead }}</p>
                @endif
            </div>
            <p class="fx-adhesion-motto" lang="fr">
                @foreach (__('adhesion.motto') as $word)<span>{{ $word }}</span>@endforeach
                <span class="fx-adhesion-motto__rule" aria-hidden="true"><i></i><i></i><i></i></span>
            </p>
        </section>

        <div class="fx-adhesion-container fx-adhesion-body">
            <aside class="fx-adhesion-aside">
                <nav class="fx-adhesion-subnav" aria-label="{{ __('adhesion.sidebar_label') }}">
                    <ul>
                        @foreach ($nav as $item)
                            <li>
                                <a href="{{ $item['href'] }}" @class(['is-active' => $item['active']]) @if ($item['active']) aria-current="page" @endif>
                                    <x-icon :name="$item['icon']" />
                                    <span>{{ __('adhesion.nav.'.$item['key']) }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </nav>

                <div class="fx-adhesion-help">
                    <img src="{{ asset('images/fx/adhesion/conseillere.webp') }}" alt="{{ __('adhesion.help.photo_alt') }}" width="183" height="264" loading="lazy">
                    <div class="fx-adhesion-help__body">
                        <h2>{{ __('adhesion.help.title') }}</h2>
                        <p>{{ __('adhesion.help.text') }}</p>
                    </div>
                    @if (Route::has('contact'))
                        <a class="fx-adhesion-help__cta" href="{{ route('contact') }}">{{ __('adhesion.help.cta') }} <x-icon name="arrow-right" /></a>
                    @endif
                </div>
            </aside>

            <div class="fx-adhesion-main">
                {{ $slot }}
            </div>
        </div>

        @isset($band)
            <div class="fx-adhesion-container">{{ $band }}</div>
        @endisset
    </div>
</x-fx-pages.shell>
