@props(['title' => 'My Account', 'active' => 'overview'])

@php
    $siteSetting = app(\Domain\Content\Repositories\SiteSettingRepository::class)->current();
    $user = auth()->user();
    $portal = app(\App\Services\Portal\PortalContext::class)->for($user);
    $company = $portal['company'];
    $displayName = $company?->displayName() ?? $user?->name;
    $initials = collect(preg_split('/\s+/', trim((string) $displayName)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: 'U';
    $logo = $company?->logoUrl();
    $roleLine = __('portal.member').($portal['tierName'] ? ' • '.$portal['tierName'] : '');
    $unread = (int) $portal['unread'];

    // The member menu, grouped as in the portal mockup. Every pre-existing entry is kept;
    // optional ones (with 'route') appear only when the route exists and its middleware admits this user.
    $has = static fn (string $name): bool => \Shared\Navigation\NavMenu::routeAllows($name, $user);
    $L = static fn (string $key): string => __('portal.nav.'.$key);
    $menu = [
        ['key' => 'overview', 'icon' => 'home', 'href' => route('account.show')],
        ['key' => 'membership', 'icon' => 'shield-check', 'children' => [
            ['key' => 'applications', 'href' => route('account.applications')],
            ['key' => 'plans', 'route' => 'plans.index'],
            ['key' => 'verification', 'route' => 'verification.index'],
            ['key' => 'profile', 'route' => 'account.profile'],
        ]],
        ['key' => 'card', 'icon' => 'credit-card', 'href' => route('account.show').'#card'],
        ['key' => 'certificate', 'icon' => 'award', 'href' => route('account.certificate')],
        ['key' => 'company', 'icon' => 'building-2', 'children' => [
            ['key' => 'company', 'route' => 'account.company.show'],
            ['key' => 'financials', 'route' => 'account.company.financials'],
            ['key' => 'investment', 'route' => 'account.company.investment'],
        ]],
        ['key' => 'documents', 'icon' => 'folder-open', 'children' => [
            ['key' => 'documents', 'href' => route('account.documents')],
            ['key' => 'print-requests', 'route' => 'account.print-requests.index'],
        ]],
        ['key' => 'digital', 'icon' => 'monitor', 'children' => [
            ['key' => 'network', 'route' => 'network.index'],
            ['key' => 'companies', 'route' => 'companies.index'],
            ['key' => 'api', 'route' => 'account.api'],
        ]],
        ['key' => 'programmes', 'icon' => 'book-open', 'children' => [
            ['key' => 'benefits', 'route' => 'account.benefits'],
            ['key' => 'transparency', 'route' => 'projects'],
            ['key' => 'votes', 'route' => 'votes.index'],
            ['key' => 'proposals', 'route' => 'proposals.index'],
            ['key' => 'petitions', 'route' => 'petitions.index'],
            ['key' => 'partner-redeem', 'route' => 'partner.vouchers.redeem'],
            ['key' => 'revenue-share', 'route' => 'operator.revenue-share.index'],
        ]],
        ['key' => 'events', 'icon' => 'calendar', 'route' => 'events'],
        ['key' => 'opportunities', 'icon' => 'briefcase', 'children' => [
            ['key' => 'opportunities', 'route' => 'opportunities.index'],
            ['key' => 'deals', 'route' => 'deals.index'],
            ['key' => 'investments', 'route' => 'investments.index'],
        ]],
        ['key' => 'messages', 'icon' => 'mail', 'route' => 'messages.index', 'badge' => $unread],
        ['key' => 'support', 'icon' => 'life-buoy', 'children' => [
            ['key' => 'inquiries', 'href' => route('inquiries.track')],
            ['key' => 'support', 'route' => 'contact'],
        ]],
        ['key' => 'payments', 'icon' => 'credit-card', 'children' => [
            ['key' => 'payments', 'route' => 'account.payments'],
            ['key' => 'dues', 'route' => 'account.dues.index'],
            ['key' => 'registration-fee', 'route' => 'account.registration-fee.index'],
        ]],
        ['key' => 'settings', 'icon' => 'settings', 'children' => [
            ['key' => 'settings', 'href' => route('account.settings')],
            ['key' => 'security', 'href' => route('account.security')],
        ]],
    ];

    $resolve = static function (array $item) use ($has): ?array {
        if (isset($item['route'])) {
            if (! $has($item['route'])) {
                return null;
            }
            $item['href'] = route($item['route']);
        }

        return $item;
    };

    $nav = [];
    foreach ($menu as $item) {
        if (isset($item['children'])) {
            $item['children'] = array_values(array_filter(array_map($resolve, $item['children'])));
            if ($item['children'] === []) {
                continue;
            }
            $item['open'] = in_array($active, array_column($item['children'], 'key'), true);
        } elseif (($item = $resolve($item)) === null) {
            continue;
        }
        $nav[] = $item;
    }

    // Quick links for the mobile bottom bar (the drawer holds everything).
    $tabs = [
        ['key' => 'overview', 'icon' => 'home', 'href' => route('account.show')],
        ['key' => 'card', 'icon' => 'credit-card', 'href' => route('account.show').'#card'],
        ['key' => 'certificate', 'icon' => 'award', 'href' => route('account.certificate')],
        ['key' => 'inquiries', 'icon' => 'message-square', 'href' => route('inquiries.track')],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        <x-seo-head :title="$title" :site-setting="$siteSetting" />

        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="FECAPME">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="theme-color" content="#003726">
        <style>@view-transition { navigation: auto; }</style>

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @fonts
            @vite(['resources/css/app.css', 'resources/css/fx/portal.css', 'resources/js/app.js'])
        @endif
    </head>
    <body class="ac-body fx-portal">
        <a class="ac-skip" href="#main">{{ __('portal.skip') }}</a>

        <div class="fx-portal-shell">
            <div class="fx-portal-backdrop" data-ac-close hidden></div>

            <aside class="fx-portal-side" id="ac-side" aria-label="{{ __('portal.menu_label') }}">
                <div class="fx-portal-brand">
                    <a href="{{ route('account.show') }}" aria-label="FECAPME">
                        <img src="{{ asset('images/brand/fecapme-emblem-128.png') }}" alt="" width="64" height="64">
                        <span><b>FECAPME</b><small>{{ __('portal.brand_sub') }}</small></span>
                    </a>
                    <button type="button" class="fx-portal-iconbtn fx-portal-close" data-ac-close aria-label="{{ __('portal.close_menu') }}"><x-icon name="x" /></button>
                </div>

                <nav aria-label="{{ __('portal.menu_label') }}" class="fx-portal-nav">
                    <ul>
                        @foreach ($nav as $item)
                            @if (! empty($item['children']) && count($item['children']) > 1)
                                <li>
                                    <details @if ($item['open']) open @endif>
                                        <summary @class(['is-active' => $item['open']])>
                                            <x-icon :name="$item['icon']" />
                                            <span>{{ $L($item['key']) }}</span>
                                            <x-icon name="chevron-down" class="fx-portal-caret" />
                                        </summary>
                                        <ul>
                                            @foreach ($item['children'] as $child)
                                                <li><a href="{{ $child['href'] }}" @if ($active === $child['key']) aria-current="page" @endif>{{ $L($child['key']) }}</a></li>
                                            @endforeach
                                        </ul>
                                    </details>
                                </li>
                            @else
                                @php
                                    $one = $item['children'][0] ?? $item;
                                    $isActive = $active === $one['key'] || $active === $item['key'];
                                @endphp
                                <li>
                                    <a href="{{ $one['href'] }}" @if ($isActive) aria-current="page" @endif>
                                        <x-icon :name="$item['icon']" />
                                        <span>{{ $L($item['key']) }}</span>
                                        @if (($item['badge'] ?? 0) > 0)
                                            <em class="fx-portal-count" aria-label="{{ $item['badge'] }} {{ __('portal.notifications') }}">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</em>
                                        @endif
                                        @if ($item['key'] === 'messages')
                                            <x-icon name="chevron-right" class="fx-portal-caret" />
                                        @endif
                                    </a>
                                </li>
                            @endif
                        @endforeach
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="fx-portal-signout"><x-icon name="log-out" /><span>{{ __('portal.sign_out') }}</span></button>
                            </form>
                        </li>
                    </ul>
                </nav>

                <div class="fx-portal-motto" aria-hidden="true">
                    <img src="{{ asset('images/fx/portal/side-monument.webp') }}" alt="" width="160" height="234" loading="lazy">
                    <p>@foreach (__('portal.motto') as $word)<span>{{ $word }}</span>@endforeach</p>
                </div>
            </aside>

            <div class="fx-portal-main">
                <header class="fx-portal-top">
                    <button type="button" class="fx-portal-iconbtn fx-portal-burger" data-ac-open aria-controls="ac-side" aria-expanded="false" aria-label="{{ __('portal.open_menu') }}"><x-icon name="menu" /></button>

                    <form class="fx-portal-search" role="search" action="{{ \Illuminate\Support\Facades\Route::has('search') ? route('search') : route('companies.index') }}" method="GET">
                        <x-icon name="search" />
                        <input type="search" name="q" placeholder="{{ __('portal.search') }}" aria-label="{{ __('portal.search') }}">
                    </form>

                    <a href="{{ $has('messages.index') ? route('messages.index') : route('account.show') }}" class="fx-portal-bell" aria-label="{{ __('portal.notifications') }}{{ $unread > 0 ? ' ('.$unread.')' : '' }}">
                        <x-icon name="bell" />
                        @if ($unread > 0)<em>{{ $unread > 99 ? '99+' : $unread }}</em>@endif
                    </a>

                    <span class="fx-portal-lang">
                        <span class="fx-portal-flag" aria-hidden="true"><i></i><i></i><i></i></span>
                        <b>{{ strtoupper(substr(app()->getLocale(), 0, 2)) }}</b>
                    </span>

                    <a href="{{ $has('account.company.show') ? route('account.company.show') : route('account.settings') }}" class="fx-portal-who">
                        @if ($logo)
                            <img src="{{ $logo }}" alt="" class="fx-portal-avatar">
                        @else
                            <span class="fx-portal-avatar" aria-hidden="true">{{ $initials }}</span>
                        @endif
                        <span><b>{{ $displayName }}</b><small>{{ $roleLine }}</small></span>
                        <x-icon name="chevron-down" />
                    </a>
                </header>

                <main id="main" tabindex="-1" class="ac-content fx-portal-content">
                    {{ $slot }}
                </main>
            </div>

            <nav class="fx-portal-tabbar" aria-label="Quick links">
                @foreach ($tabs as $item)
                    <a href="{{ $item['href'] }}" @if ($active === $item['key']) aria-current="page" @endif>
                        <x-icon :name="$item['icon']" />
                        <span>{{ $L($item['key']) }}</span>
                    </a>
                @endforeach
                <button type="button" data-ac-open aria-controls="ac-side" aria-label="{{ __('portal.open_menu') }}">
                    <x-icon name="menu" />
                    <span>Menu</span>
                </button>
            </nav>
        </div>

        <div class="ac-toast" id="ac-toast" role="status" aria-live="polite"></div>

        <script>
            (function () {
                var side = document.getElementById('ac-side');
                var back = document.querySelector('.fx-portal-backdrop');
                var openers = document.querySelectorAll('[data-ac-open]');

                function setOpen(on) {
                    side.classList.toggle('is-open', on);
                    back.hidden = !on;
                    document.body.classList.toggle('ac-lock', on);
                    openers.forEach(function (b) { b.setAttribute('aria-expanded', on ? 'true' : 'false'); });
                    if (on) { var first = side.querySelector('.fx-portal-nav a, .fx-portal-nav summary'); if (first) first.focus({ preventScroll: true }); }
                }

                openers.forEach(function (b) { b.addEventListener('click', function () { setOpen(true); }); });
                document.querySelectorAll('[data-ac-close]').forEach(function (b) { b.addEventListener('click', function () { setOpen(false); }); });
                side.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', function () { setOpen(false); }); });
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });

                if ('serviceWorker' in navigator && location.protocol === 'https:') {
                    window.addEventListener('load', function () { navigator.serviceWorker.register('/sw.js').catch(function () {}); });
                }
            })();
        </script>

        {{ $scripts ?? '' }}
    </body>
</html>
