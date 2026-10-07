@php
    // Items live in config/admin.php (nav); contexts may append from their providers.
    // NavMenu keeps the route / `can:` / gate filtering — never bypass it here.
    $groups = \Shared\Navigation\NavMenu::build((array) config('admin.nav', []), auth()->user(), (array) config('admin.groups', []));
    $badges = app(\App\Services\Admin\AdminOverview::class)->badges();
    $t = static fn (string $ns, string $key): string => \Illuminate\Support\Facades\Lang::has("admin.$ns.$key") ? __("admin.$ns.$key") : $key;
@endphp

<nav class="fx-admin-nav" aria-label="Admin">
    @foreach ($groups as $group => $items)
        <details class="fx-admin-nav__group" open>
            <summary class="fx-admin-nav__group-title">
                <span>{{ $t('groups', $group) }}</span>
                <x-icon name="chevron-down" class="fx-admin-nav__chevron" />
            </summary>
            <ul class="fx-admin-nav__list">
                @foreach ($items as $item)
                    <li>
                        <a
                            href="{{ $item['href'] }}"
                            title="{{ $t('nav', $item['label']) }}"
                            @if ($item['active']) aria-current="page" @endif
                            @class(['fx-admin-nav__link', 'is-active' => $item['active']])
                        >
                            <x-icon :name="$item['icon']" class="fx-admin-nav__icon" />
                            <span class="fx-admin-nav__label">{{ $t('nav', $item['label']) }}</span>
                            @if (($badges[$item['route']] ?? 0) > 0)
                                <span class="fx-admin-nav__badge">{{ $badges[$item['route']] > 99 ? '99+' : $badges[$item['route']] }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </details>
    @endforeach
</nav>
