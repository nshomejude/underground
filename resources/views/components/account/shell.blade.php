@props(['title' => 'My Account', 'active' => 'overview'])

@php
    $siteSetting = app(\Domain\Content\Repositories\SiteSettingRepository::class)->current();
    $user = auth()->user();
    $initials = collect(preg_split('/\s+/', trim((string) $user?->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: 'U';

    // The full member menu, identical on desktop (sidebar) and mobile (drawer), in groups.
    // Optional items (with 'route') appear when the route is registered and its middleware would admit this user.
    $has = static fn (string $name): bool => \Shared\Navigation\NavMenu::routeAllows($name, $user);
    $menu = [
        'My membership' => [
            ['key' => 'overview', 'label' => 'Overview', 'icon' => 'home', 'href' => route('account.show')],
            ['key' => 'card', 'label' => 'Membership Card', 'icon' => 'credit-card', 'href' => route('account.show').'#card'],
            ['key' => 'certificate', 'label' => 'Certificate', 'icon' => 'award', 'href' => route('account.certificate')],
            ['key' => 'profile', 'label' => 'My Profile', 'icon' => 'user', 'route' => 'account.profile'],
            ['key' => 'verification', 'label' => 'Verification', 'icon' => 'fingerprint', 'route' => 'verification.index'],
            ['key' => 'plans', 'label' => 'Plans & Upgrade', 'icon' => 'gem', 'route' => 'plans.index'],
        ],
        'Fees & payments' => [
            ['key' => 'registration-fee', 'label' => 'Registration fee', 'icon' => 'credit-card', 'route' => 'account.registration-fee.index'],
            ['key' => 'dues', 'label' => 'Dues', 'icon' => 'credit-card', 'route' => 'account.dues.index'],
            ['key' => 'print-requests', 'label' => 'Printing', 'icon' => 'file-text', 'route' => 'account.print-requests.index'],
            ['key' => 'payments', 'label' => 'Payments', 'icon' => 'credit-card', 'route' => 'account.payments'],
        ],
        'My company' => [
            ['key' => 'company', 'label' => 'My Company', 'icon' => 'building-2', 'route' => 'account.company.show'],
            ['key' => 'financials', 'label' => 'Financials', 'icon' => 'target', 'route' => 'account.company.financials'],
            ['key' => 'investment', 'label' => 'Fundraising', 'icon' => 'gem', 'route' => 'account.company.investment'],
        ],
        'Network' => [
            ['key' => 'network', 'label' => 'Network', 'icon' => 'users', 'route' => 'network.index'],
            ['key' => 'companies', 'label' => 'Companies', 'icon' => 'building-2', 'route' => 'companies.index'],
            ['key' => 'messages', 'label' => 'Messages', 'icon' => 'message-square', 'route' => 'messages.index'],
            ['key' => 'opportunities', 'label' => 'Opportunities', 'icon' => 'briefcase', 'route' => 'opportunities.index'],
            ['key' => 'deals', 'label' => 'Deals', 'icon' => 'handshake', 'route' => 'deals.index'],
            ['key' => 'investments', 'label' => 'Invest', 'icon' => 'target', 'route' => 'investments.index'],
        ],
        'Governance' => [
            ['key' => 'votes', 'label' => 'Votes', 'icon' => 'check-circle', 'route' => 'votes.index'],
            ['key' => 'proposals', 'label' => 'Proposals', 'icon' => 'file-text', 'route' => 'proposals.index'],
            ['key' => 'petitions', 'label' => 'Petitions', 'icon' => 'flag', 'route' => 'petitions.index'],
        ],
        'Programmes' => [
            ['key' => 'benefits', 'label' => 'Benefits', 'icon' => 'award', 'route' => 'account.benefits'],
            ['key' => 'transparency', 'label' => 'Projects', 'icon' => 'rotate-cw', 'route' => 'projects'],
            ['key' => 'partner-redeem', 'label' => 'Redeem vouchers', 'icon' => 'check-circle', 'route' => 'partner.vouchers.redeem'],
            ['key' => 'revenue-share', 'label' => 'Revenue share', 'icon' => 'handshake', 'route' => 'operator.revenue-share.index'],
        ],
        'Account' => [
            ['key' => 'applications', 'label' => 'Applications', 'icon' => 'file-text', 'href' => route('account.applications')],
            ['key' => 'inquiries', 'label' => 'Inquiries', 'icon' => 'message-square', 'href' => route('inquiries.track')],
            ['key' => 'documents', 'label' => 'Documents', 'icon' => 'folder-open', 'href' => route('account.documents')],
            ['key' => 'api', 'label' => 'API & Webhooks', 'icon' => 'key-round', 'route' => 'account.api'],
            ['key' => 'security', 'label' => 'Security', 'icon' => 'shield-check', 'href' => route('account.security')],
            ['key' => 'settings', 'label' => 'Settings', 'icon' => 'settings', 'href' => route('account.settings')],
        ],
    ];
    $nav = [];
    foreach ($menu as $group => $items) {
        foreach ($items as $item) {
            if (isset($item['route'])) {
                if (! $has($item['route'])) {
                    continue;
                }
                $item['href'] = route($item['route']);
            }
            $nav[] = ['key' => $item['key'], 'label' => $item['label'], 'icon' => $item['icon'], 'href' => $item['href'], 'group' => $group];
        }
    }

    // Quick links for the mobile bottom bar (the drawer holds everything).
    $tabs = collect($nav)->whereIn('key', ['overview', 'card', 'certificate', 'inquiries'])->values();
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
        <meta name="apple-mobile-web-app-title" content="Underground">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <style>@view-transition { navigation: auto; }</style>

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @fonts
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
    </head>
    <body class="ac-body">
        <a class="ac-skip" href="#main">Skip to main content</a>

        <div class="ac-shell">
            <div class="ac-backdrop" data-ac-close hidden></div>

            <aside class="ac-side" id="ac-side" aria-label="Member menu">
                <span class="ac-grab" aria-hidden="true"></span>
                <div class="ac-side-head">
                    <a href="{{ route('account.show') }}" class="ac-brand" aria-label="Underground member area">
                        <span class="ac-mono" aria-hidden="true">U</span>
                        <span><b>Underground</b><small>Member Network</small></span>
                    </a>
                    <button type="button" class="ac-iconbtn ac-close" data-ac-close aria-label="Close menu"><x-icon name="x" /></button>
                </div>

                <div class="ac-sheet-user">
                    <span class="ac-avatar" aria-hidden="true">{{ $initials }}</span>
                    <span class="ac-sheet-who"><b>{{ $user?->name }}</b><small>{{ $user?->email }}</small></span>
                </div>

                <nav aria-label="Member area" class="ac-nav-wrap">
                    <ul class="ac-nav">
                        @foreach ($nav as $item)
                            @if ($loop->first || $nav[$loop->index - 1]['group'] !== $item['group'])
                                <li class="ac-nav-group" aria-hidden="true">{{ $item['group'] }}</li>
                            @endif
                            <li>
                                <a href="{{ $item['href'] }}" @if ($active === $item['key']) aria-current="page" @endif>
                                    <x-icon :name="$item['icon']" />
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            </li>
                        @endforeach
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="ac-signout"><x-icon name="log-out" /><span>Sign out</span></button>
                            </form>
                        </li>
                    </ul>
                </nav>

                <div class="ac-foot">
                    <a href="{{ route('home') }}" class="ac-foot-link"><x-icon name="globe" /><span>Visit website</span></a>
                </div>
            </aside>

            <div class="ac-main">
                <header class="ac-mbar">
                    <a href="{{ route('account.show') }}" class="ac-mono ac-mono-sm" aria-label="Underground member area">U</a>
                    <span class="ac-mbar-title">{{ $title }}</span>
                    <button type="button" class="ac-avatar ac-avatar-btn" data-ac-open aria-controls="ac-side" aria-expanded="false" aria-label="Open account menu">{{ $initials }}</button>
                </header>

                <main id="main" tabindex="-1" class="ac-content">
                    {{ $slot }}
                </main>
            </div>

            <nav class="ac-tabbar" aria-label="Quick links">
                @foreach ($tabs as $item)
                    <a href="{{ $item['href'] }}" @if ($active === $item['key']) aria-current="page" @endif>
                        <x-icon :name="$item['icon']" />
                        <span>{{ $item['key'] === 'card' ? 'Card' : $item['label'] }}</span>
                    </a>
                @endforeach
                <button type="button" data-ac-open aria-controls="ac-side" aria-label="Open full menu">
                    <x-icon name="menu" />
                    <span>Menu</span>
                </button>
            </nav>
        </div>

        <div class="ac-toast" id="ac-toast" role="status" aria-live="polite"></div>

        <script>
            (function () {
                var side = document.getElementById('ac-side');
                var back = document.querySelector('.ac-backdrop');
                var openers = document.querySelectorAll('[data-ac-open]');
                var buzz = function () { if (navigator.vibrate) { try { navigator.vibrate(8); } catch (e) {} } };

                function setOpen(on) {
                    side.classList.toggle('is-open', on);
                    side.style.transform = '';
                    back.hidden = !on;
                    document.body.classList.toggle('ac-lock', on);
                    openers.forEach(function (b) { b.setAttribute('aria-expanded', on ? 'true' : 'false'); });
                    if (on) { var first = side.querySelector('.ac-nav a'); if (first) first.focus({ preventScroll: true }); }
                }

                openers.forEach(function (b) { b.addEventListener('click', function () { buzz(); setOpen(true); }); });
                document.querySelectorAll('[data-ac-close]').forEach(function (b) { b.addEventListener('click', function () { setOpen(false); }); });
                side.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', function () { buzz(); setOpen(false); }); });
                document.querySelectorAll('.ac-tabbar a').forEach(function (a) { a.addEventListener('click', buzz); });
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });

                // swipe the sheet down to dismiss (mobile)
                var startY = null, dy = 0;
                var handle = side.querySelector('.ac-grab');
                [handle, side.querySelector('.ac-side-head'), side.querySelector('.ac-sheet-user')].forEach(function (el) {
                    if (!el) return;
                    el.addEventListener('touchstart', function (e) { startY = e.touches[0].clientY; dy = 0; side.style.transition = 'none'; }, { passive: true });
                    el.addEventListener('touchmove', function (e) {
                        if (startY === null) return;
                        dy = Math.max(0, e.touches[0].clientY - startY);
                        side.style.transform = 'translateY(' + dy + 'px)';
                    }, { passive: true });
                    el.addEventListener('touchend', function () {
                        if (startY === null) return;
                        side.style.transition = '';
                        if (dy > 90) { setOpen(false); } else { side.style.transform = ''; }
                        startY = null;
                    });
                });

                if ('serviceWorker' in navigator && location.protocol === 'https:') {
                    window.addEventListener('load', function () { navigator.serviceWorker.register('/sw.js').catch(function () {}); });
                }
            })();
        </script>

        {{ $scripts ?? '' }}
    </body>
</html>
