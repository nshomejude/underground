<x-account.shell title="Payments" active="payments">
    <header class="ac-top"><div><p class="ac-eyebrow">Member Account</p><h1>Payments</h1></div></header>
    <div class="ac-narrow">
        @if ($page['data'] === [])
            <div class="ac-panel ac-stack">
                <div class="ac-ph">
                    <x-icon name="credit-card" class="ac-pi" />
                    <h3 class="ac-h3">No payments yet</h3>
                </div>
                <p class="ac-lead">Dues, plan upgrades and project contributions you pay by mobile money appear here.</p>
            </div>
        @else
            <div class="ac-panel ac-stack">
                <ul class="ac-list">
                    @foreach ($page['data'] as $p)
                        <li class="ac-row">
                            <span>
                                <a href="{{ route('payments.status', $p['id']) }}">{{ $p['description'] ?: ucfirst(str_replace('_', ' ', $p['purpose'])) }}</a><br>
                                <small>{{ \Illuminate\Support\Carbon::parse($p['created_at'])->format('j M Y, H:i') }}</small>
                            </span>
                            <b>{{ number_format($p['amount_minor'], 0, '.', ' ') }} {{ $p['currency'] }}</b>
                            <x-status-badge :label="ucfirst($p['status'])" :tone="$p['status'] === 'succeeded' ? 'success' : (in_array($p['status'], ['failed', 'expired'], true) ? 'danger' : 'info')" />
                        </li>
                    @endforeach
                </ul>
                @if ($page['meta']['next_cursor'])
                    <a class="ac-btn ac-fit" href="{{ route('account.payments', ['cursor' => $page['meta']['next_cursor']]) }}">Older payments</a>
                @endif
            </div>
        @endif
    </div>
</x-account.shell>
