<nav class="mb-4 flex flex-wrap gap-2" aria-label="Benefits admin">
    @foreach ([
        'admin.benefits.index' => 'Benefits',
        'admin.benefit-partners.index' => 'Partners',
        'admin.benefits.report' => 'Redemption report',
        'admin.benefits.redeem' => 'Redeem a voucher',
        'admin.analytics.index' => 'Analytics',
    ] as $name => $label)
        <a href="{{ route($name) }}" class="rounded-adm border px-3 py-1.5 text-xs font-semibold uppercase tracking-wider {{ request()->routeIs($name) ? 'border-gold text-gold' : 'border-hairline text-body hover:text-cream' }}">{{ $label }}</a>
    @endforeach
</nav>
@if (session('status'))
    <p class="mb-4 rounded-adm border border-success/40 bg-success/10 px-4 py-2 text-sm text-success" role="status">{{ session('status') }}</p>
@endif
