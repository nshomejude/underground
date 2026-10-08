@props([
    'title' => null,
    'eyebrow' => 'Admin',
    'description' => null,
    'maxWidth' => 'max-w-7xl',
    // Dashboard renders its own page heading; every other page keeps the shared one.
    'bare' => false,
])

@php
    $overview = app(\App\Services\Admin\AdminOverview::class);
    $badges = $overview->badges();
    $notificationCount = array_sum($badges);
    $quickCreate = array_filter((array) config('admin.quick_create', []), static fn (string $route): bool => Route::has($route));
    $user = auth()->user();
    $isFinance = $user !== null && \Illuminate\Support\Facades\Gate::forUser($user)->allows('finance');
    $navLabel = static fn (string $key): string => \Illuminate\Support\Facades\Lang::has("admin.nav.$key") ? __("admin.nav.$key") : $key;
    $version = (string) config('app.version', '1.0.0');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ? $title . ' — Admin — ' . config('app.name', 'FECAPME') : 'Admin — ' . config('app.name', 'FECAPME') }}</title>
        <link rel="icon" href="{{ asset('images/brand/favicon.ico') }}">

        {{-- Blocking, pre-paint: apply the saved theme / collapsed sidebar
             before first render so neither ever flashes. --}}
        <script>
            (function () {
                try {
                    if (localStorage.getItem('fx-admin-theme') === 'dark') {
                        document.documentElement.setAttribute('data-admin-theme', 'dark');
                    }
                    if (localStorage.getItem('fx-admin-collapsed') === '1') {
                        document.documentElement.setAttribute('data-admin-collapsed', '1');
                    }
                } catch (e) {}
            })();
        </script>

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @fonts
            @vite(['resources/css/app.css', 'resources/css/fx/admin.css', 'resources/css/fx/admin-member.css', 'resources/js/app.js'])
        @endif
    </head>
    <body class="fx-admin min-h-screen font-sans text-sm antialiased">
        <a href="#fx-admin-main" class="fx-admin-skip">{{ __('Skip to content') }}</a>

        <div class="fx-admin-frame">
            {{-- Sidebar (desktop: fixed column; mobile: off-canvas drawer) --}}
            <div class="fx-admin-drawer__scrim" aria-hidden="true"></div>

            <aside class="fx-admin-sidebar" id="fx-admin-sidebar" aria-label="{{ __('admin.administration') }}">
                <div class="fx-admin-sidebar__brand">
                    <a href="{{ route('admin.index') }}" class="fx-admin-brand">
                        <img src="{{ asset('images/brand/fecapme-emblem-128.webp') }}" alt="" width="56" height="56" class="fx-admin-brand__emblem">
                        <span class="fx-admin-brand__text">
                            <span class="fx-admin-brand__name">FECAPME</span>
                            <span class="fx-admin-brand__federation">{{ __('admin.federation') }}</span>
                        </span>
                    </a>
                    <button type="button" data-fx-admin-close class="fx-admin-iconbtn fx-admin-sidebar__close" aria-label="{{ __('admin.close_menu') }}">
                        <x-icon name="x" class="h-4 w-4" />
                    </button>
                </div>

                <div class="fx-admin-sidebar__scroll">
                    <x-admin.sidebar-nav />
                </div>

                <div class="fx-admin-sidebar__foot">
                    <img src="{{ asset('images/fx/admin/sidebar-monument.webp') }}" alt="" class="fx-admin-sidebar__monument" loading="lazy">
                    <div class="fx-admin-sidebar__version">
                        <span class="fx-admin-sidebar__version-name">FECAPME</span>
                        <span>{{ __('admin.administration') }}</span>
                        <span class="fx-admin-sidebar__version-num">v{{ $version }}</span>
                    </div>
                </div>
            </aside>

            {{-- Main column --}}
            <div class="fx-admin-main">
                <header class="fx-admin-topbar">
                    <button
                        type="button"
                        data-fx-admin-menu
                        aria-label="{{ __('admin.open_menu') }}"
                        aria-expanded="false"
                        aria-controls="fx-admin-sidebar"
                        class="fx-admin-iconbtn"
                    >
                        <x-icon name="menu" class="h-5 w-5" />
                    </button>

                    @if (Route::has('admin.companies.index'))
                        <form method="GET" action="{{ route('admin.companies.index') }}" role="search" class="fx-admin-search">
                            <label for="fx-admin-search" class="sr-only">{{ __('admin.search_label') }}</label>
                            <x-icon name="search" class="fx-admin-search__icon" />
                            <input id="fx-admin-search" type="search" name="q" value="{{ request()->routeIs('admin.companies.index') ? request('q') : '' }}" placeholder="{{ __('admin.search_placeholder') }}" autocomplete="off">
                        </form>
                    @else
                        <div class="fx-admin-search fx-admin-search--spacer"></div>
                    @endif

                    <div class="fx-admin-topbar__tools">
                        @if ($quickCreate !== [])
                            <details class="fx-admin-pop fx-admin-create">
                                <summary class="fx-admin-create__btn">
                                    <x-icon name="plus" class="h-4 w-4" />
                                    <span class="fx-admin-hide-sm">{{ __('admin_member.create.label') }}</span>
                                    <x-icon name="chevron-down" class="h-3.5 w-3.5" />
                                </summary>
                                <div class="fx-admin-pop__panel">
                                    <p class="fx-admin-pop__title">{{ __('admin_member.create.title') }}</p>
                                    @foreach ($quickCreate as $key => $route)
                                        <a href="{{ route($route) }}" class="fx-admin-pop__item"><span>{{ __('admin_member.create.'.$key) }}</span></a>
                                    @endforeach
                                </div>
                            </details>
                        @endif

                        <span class="fx-admin-locale" title="{{ app()->getLocale() }}">
                            <svg viewBox="0 0 30 30" class="fx-admin-locale__flag" aria-hidden="true">
                                <clipPath id="fx-flag-clip"><circle cx="15" cy="15" r="15" /></clipPath>
                                <g clip-path="url(#fx-flag-clip)">
                                    <rect width="10" height="30" fill="#007A5E" /><rect x="10" width="10" height="30" fill="#CE1126" /><rect x="20" width="10" height="30" fill="#FCD116" />
                                    <path d="M15 11.2l1 3h3.1l-2.5 1.8 1 3-2.6-1.9-2.6 1.9 1-3-2.5-1.8H14z" fill="#FCD116" />
                                </g>
                            </svg>
                            <span>{{ strtoupper(substr(app()->getLocale(), 0, 2)) }}</span>
                        </span>

                        <details class="fx-admin-pop">
                            <summary class="fx-admin-iconbtn" aria-label="{{ __('admin.notifications') }}">
                                <x-icon name="bell" class="h-5 w-5" />
                                @if ($notificationCount > 0)
                                    <span class="fx-admin-count">{{ $notificationCount > 99 ? '99+' : $notificationCount }}</span>
                                @endif
                            </summary>
                            <div class="fx-admin-pop__panel">
                                <p class="fx-admin-pop__title">{{ __('admin.notifications') }}</p>
                                @forelse ($badges as $route => $count)
                                    <a href="{{ route($route) }}" class="fx-admin-pop__item">
                                        <span>{{ $navLabel($route === 'admin.applications.index' ? 'Applications' : 'Inquiries') }}</span>
                                        <span class="fx-admin-nav__badge">{{ $count }}</span>
                                    </a>
                                @empty
                                    <p class="fx-admin-pop__empty">{{ __('admin.notifications_empty') }}</p>
                                @endforelse
                            </div>
                        </details>

                        @php($alerts = $user !== null ? $overview->alerts($isFinance) : [])
                        <details class="fx-admin-pop">
                            <summary class="fx-admin-iconbtn" aria-label="{{ __('admin_member.alerts.title') }}">
                                <x-icon name="triangle-alert" class="h-5 w-5" />
                                @if ($alerts !== [])
                                    <span class="fx-admin-count fx-admin-count--gold">{{ min(99, array_sum(array_column($alerts, 'count'))) }}</span>
                                @endif
                            </summary>
                            <div class="fx-admin-pop__panel">
                                <p class="fx-admin-pop__title">{{ __('admin_member.alerts.title') }}</p>
                                @forelse ($alerts as $key => $alert)
                                    <a href="{{ route($alert['route']) }}" class="fx-admin-pop__item">
                                        <span>{{ __('admin_member.alerts.'.$key) }}</span>
                                        <span class="fx-admin-nav__badge">{{ $alert['count'] }}</span>
                                    </a>
                                @empty
                                    <p class="fx-admin-pop__empty">{{ __('admin_member.alerts.empty') }}</p>
                                @endforelse
                            </div>
                        </details>

                        <button type="button" data-fx-admin-fullscreen class="fx-admin-iconbtn fx-admin-hide-sm" aria-label="{{ __('admin.fullscreen') }}">
                            <x-icon name="maximize" class="h-5 w-5" />
                        </button>

                        <button type="button" data-fx-admin-theme class="fx-admin-iconbtn fx-admin-hide-sm" aria-label="{{ __('admin.theme') }}">
                            <x-icon name="moon" class="h-5 w-5" data-fx-theme-icon="light" />
                            <x-icon name="sun" class="hidden h-5 w-5" data-fx-theme-icon="dark" />
                        </button>

                        @auth
                            <details class="fx-admin-pop fx-admin-user">
                                <summary class="fx-admin-user__summary">
                                    <span class="fx-admin-user__avatar" aria-hidden="true">
                                        <x-icon name="user" class="h-6 w-6" />
                                    </span>
                                    <span class="fx-admin-user__text">
                                        <span class="fx-admin-user__name">{{ $user->name }}</span>
                                        <span class="fx-admin-user__role">{{ $isFinance ? __('admin.role_finance') : __('admin.role_admin') }}</span>
                                    </span>
                                    <x-icon name="chevron-down" class="h-4 w-4 shrink-0" />
                                </summary>
                                <div class="fx-admin-pop__panel fx-admin-pop__panel--right">
                                    @if (Route::has('account.show'))
                                        <a href="{{ route('account.show') }}" class="fx-admin-pop__item"><x-icon name="user" class="h-4 w-4" /><span>{{ $user->email }}</span></a>
                                    @endif
                                    <a href="{{ url('/') }}" class="fx-admin-pop__item"><x-icon name="arrow-left" class="h-4 w-4" /><span>{{ __('admin.view_site') }}</span></a>
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button type="submit" class="fx-admin-pop__item"><x-icon name="log-out" class="h-4 w-4" /><span>{{ __('admin.logout') }}</span></button>
                                    </form>
                                </div>
                            </details>
                        @endauth
                    </div>
                </header>

                <main id="fx-admin-main" class="fx-admin-content">
                    <div class="mx-auto flex w-full {{ $bare ? 'fx-admin-wide' : $maxWidth }} flex-col gap-6">
                        @if ($title && ! $bare)
                            <nav aria-label="Breadcrumb" class="fx-admin-crumbs">
                                <a href="{{ route('admin.index') }}">{{ __('admin.breadcrumb_root') }}</a>
                                <x-icon name="chevron-right" class="h-3 w-3 shrink-0" />
                                <span>{{ $eyebrow }}</span>
                            </nav>
                            <div class="fx-admin-pagehead">
                                <div class="flex flex-col gap-1">
                                    <h1 class="fx-admin-title">{{ $title }}</h1>
                                    @if ($description)
                                        <p class="fx-admin-subtitle">{{ $description }}</p>
                                    @endif
                                </div>
                                @isset($actions)
                                    <div class="flex shrink-0 flex-wrap items-center gap-3">
                                        {{ $actions }}
                                    </div>
                                @endisset
                            </div>
                        @endif

                        @if (session('status'))
                            <div class="fx-admin-flash fx-admin-flash--ok" role="status">
                                <x-icon name="check-circle" class="h-4 w-4 shrink-0" />
                                {{ session('status') }}
                            </div>
                        @endif

                        @if (session('error'))
                            <div class="fx-admin-flash fx-admin-flash--error" role="alert">
                                <x-icon name="triangle-alert" class="h-4 w-4 shrink-0" />
                                {{ session('error') }}
                            </div>
                        @endif

                        {{ $slot }}
                    </div>
                </main>
            </div>
        </div>

        <script>
            (function () {
                var root = document.documentElement;
                var sidebar = document.getElementById('fx-admin-sidebar');
                var menu = document.querySelector('[data-fx-admin-menu]');
                var desktop = window.matchMedia('(min-width: 1024px)');
                var store = function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} };

                var setOpen = function (open) {
                    root.toggleAttribute('data-admin-drawer', open);
                    menu.setAttribute('aria-expanded', open ? 'true' : 'false');
                    if (open) { sidebar.querySelector('a, button')?.focus(); }
                };

                menu.addEventListener('click', function () {
                    if (desktop.matches) {
                        var collapsed = !root.hasAttribute('data-admin-collapsed');
                        root.toggleAttribute('data-admin-collapsed', collapsed);
                        store('fx-admin-collapsed', collapsed ? '1' : '0');
                        menu.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                    } else {
                        setOpen(!root.hasAttribute('data-admin-drawer'));
                    }
                });
                document.querySelectorAll('[data-fx-admin-close], .fx-admin-drawer__scrim').forEach(function (el) {
                    el.addEventListener('click', function () { setOpen(false); menu.focus(); });
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && root.hasAttribute('data-admin-drawer')) { setOpen(false); menu.focus(); }
                });

                var fs = document.querySelector('[data-fx-admin-fullscreen]');
                if (fs) {
                    fs.addEventListener('click', function () {
                        if (document.fullscreenElement) { document.exitFullscreen(); } else if (root.requestFullscreen) { root.requestFullscreen(); }
                    });
                }

                var theme = document.querySelector('[data-fx-admin-theme]');
                var syncTheme = function () {
                    var dark = root.getAttribute('data-admin-theme') === 'dark';
                    theme.querySelector('[data-fx-theme-icon="light"]').classList.toggle('hidden', dark);
                    theme.querySelector('[data-fx-theme-icon="dark"]').classList.toggle('hidden', !dark);
                };
                if (theme) {
                    syncTheme();
                    theme.addEventListener('click', function () {
                        var dark = root.getAttribute('data-admin-theme') !== 'dark';
                        if (dark) { root.setAttribute('data-admin-theme', 'dark'); } else { root.removeAttribute('data-admin-theme'); }
                        store('fx-admin-theme', dark ? 'dark' : 'light');
                        syncTheme();
                    });
                }

                // Close popovers when clicking elsewhere.
                document.addEventListener('click', function (e) {
                    document.querySelectorAll('details.fx-admin-pop[open]').forEach(function (d) {
                        if (!d.contains(e.target)) { d.removeAttribute('open'); }
                    });
                });
            })();
        </script>
    </body>
</html>
