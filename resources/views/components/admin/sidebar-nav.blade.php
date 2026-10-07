@php
    // Items live in config/admin.php (nav); contexts may append from their providers.
    $groups = \Shared\Navigation\NavMenu::build((array) config('admin.nav', []), auth()->user(), (array) config('admin.groups', []));
@endphp

<nav class="flex flex-col gap-4" aria-label="Admin">
    @foreach ($groups as $group => $items)
        <div class="flex flex-col gap-0.5">
            <p class="px-2.5 pb-1 text-[11px] font-semibold uppercase tracking-wider text-muted/70">{{ $group }}</p>
            @foreach ($items as $item)
                <a
                    href="{{ $item['href'] }}"
                    @class([
                        'group flex items-center gap-2.5 rounded-adm px-2.5 py-1.5 text-[13px] font-medium transition-colors',
                        'bg-gold/10 text-gold' => $item['active'],
                        'text-body hover:bg-surface-raised hover:text-cream' => ! $item['active'],
                    ])
                >
                    <x-icon
                        :name="$item['icon']"
                        @class([
                            'h-4 w-4 shrink-0',
                            'text-gold' => $item['active'],
                            'text-muted group-hover:text-body' => ! $item['active'],
                        ])
                    />
                    {{ $item['label'] }}
                </a>
            @endforeach
        </div>
    @endforeach
</nav>
