@php
    // Items live in config/admin.php (nav); contexts may append from their providers.
    // NavMenu keeps the route / `can:` / gate filtering — never bypass it here.
    $groups = \Shared\Navigation\NavMenu::build((array) config('admin.nav', []), auth()->user(), (array) config('admin.groups', []));
    $badges = app(\App\Services\Admin\AdminOverview::class)->badges();
    $t = static fn (string $ns, string $key): string => \Illuminate\Support\Facades\Lang::has("admin.$ns.$key") ? __("admin.$ns.$key") : $key;
    $groupIcons = [
        'Overview' => 'chart-line', 'Membership' => 'users', 'Companies & Investment' => 'building-2',
        'Governance' => 'landmark', 'Network' => 'globe', 'Projects' => 'target', 'Finance' => 'coins',
        'Revenue share' => 'handshake', 'Content' => 'newspaper', 'System' => 'settings',
    ];
    // The dashboard is a top-level row, as in the mockup; every group becomes an expandable module.
    $top = [];
    foreach ($groups as $g => $items) {
        foreach ($items as $i => $item) {
            if ($item['route'] === 'admin.index') {
                $top[] = $item;
                unset($groups[$g][$i]);
            }
        }
        $groups[$g] = array_values($groups[$g]);
    }
    $groups = array_filter($groups);
    $badge = static fn (int $n): string => $n > 99 ? '99+' : (string) $n;
@endphp

<nav class="fx-admin-nav" aria-label="Admin">
    <ul class="fx-admin-nav__list">
        @foreach ($top as $item)
            <li>
                <a href="{{ $item['href'] }}" title="{{ $t('nav', $item['label']) }}" @if ($item['active']) aria-current="page" @endif @class(['fx-admin-nav__link', 'is-active' => $item['active']])>
                    <x-icon name="home" class="fx-admin-nav__icon" />
                    <span class="fx-admin-nav__label">{{ $t('nav', $item['label']) }}</span>
                </a>
            </li>
        @endforeach

        @foreach ($groups as $group => $items)
            @php
                $open = collect($items)->contains('active', true);
                $count = collect($items)->sum(fn ($i) => $badges[$i['route']] ?? 0);
            @endphp
            <li>
                <details class="fx-admin-nav__group" @if ($open) open @endif>
                    <summary @class(['fx-admin-nav__link', 'fx-admin-nav__parent', 'is-open-active' => $open]) title="{{ $t('groups', $group) }}">
                        <x-icon :name="$groupIcons[$group] ?? 'folder-open'" class="fx-admin-nav__icon" />
                        <span class="fx-admin-nav__label">{{ $t('groups', $group) }}</span>
                        @if ($count > 0)
                            <span class="fx-admin-nav__badge">{{ $badge($count) }}</span>
                        @endif
                        <x-icon name="chevron-down" class="fx-admin-nav__chevron" />
                    </summary>
                    <ul class="fx-admin-nav__sub">
                        @foreach ($items as $item)
                            <li>
                                <a href="{{ $item['href'] }}" title="{{ $t('nav', $item['label']) }}" @if ($item['active']) aria-current="page" @endif @class(['fx-admin-nav__link', 'fx-admin-nav__child', 'is-active' => $item['active']])>
                                    <x-icon :name="$item['icon']" class="fx-admin-nav__icon fx-admin-nav__icon--sm" />
                                    <span class="fx-admin-nav__label">{{ $t('nav', $item['label']) }}</span>
                                    @if (($badges[$item['route']] ?? 0) > 0)
                                        <span class="fx-admin-nav__badge">{{ $badge($badges[$item['route']]) }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </details>
            </li>
        @endforeach
    </ul>
</nav>
