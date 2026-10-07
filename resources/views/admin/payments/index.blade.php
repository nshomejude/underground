<x-admin.shell title="Payments">
    @if (session('status'))
        <p class="mb-4 rounded-adm border border-gold/40 bg-gold/10 p-3 text-sm text-cream" role="status">{{ session('status') }}</p>
    @endif

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <nav class="flex flex-wrap gap-2" aria-label="Filter by status">
            @foreach (['all', 'pending', 'processing', 'succeeded', 'failed', 'expired', 'refunded'] as $s)
                @php $current = ($filters['status'] ?? 'all') === $s; @endphp
                <a href="{{ route('admin.payments.index', array_filter(['status' => $s === 'all' ? null : $s, 'purpose' => $filters['purpose'] ?? null])) }}"
                   class="rounded-adm border px-3 py-1.5 text-xs font-semibold uppercase tracking-wider {{ $current ? 'border-gold text-gold' : 'border-hairline text-body hover:text-cream' }}">{{ ucfirst($s) }}</a>
            @endforeach
        </nav>
        <div class="flex gap-3 text-xs font-semibold uppercase tracking-wider">
            <a class="text-gold hover:text-gold-bright" href="{{ route('admin.payments.reconciliation') }}">Reconciliation ({{ $openExceptions }})</a>
            <a class="text-gold hover:text-gold-bright" href="{{ route('admin.payments.manual.create') }}">Record manual payment</a>
        </div>
    </div>

    <div class="overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
        <table class="w-full min-w-[820px] border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-hairline bg-surface-raised/40 text-[11px] font-medium uppercase tracking-wider text-muted">
                    <th class="px-4 py-3 font-semibold">Created</th>
                    <th class="px-4 py-3 font-semibold">Purpose</th>
                    <th class="px-4 py-3 font-semibold">Payable</th>
                    <th class="px-4 py-3 font-semibold">Member</th>
                    <th class="px-4 py-3 font-semibold text-right">Amount</th>
                    <th class="px-4 py-3 font-semibold">Channel</th>
                    <th class="px-4 py-3 font-semibold">Status</th>
                    <th class="px-4 py-3 font-semibold text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($page['data'] as $p)
                    <tr class="border-b border-hairline last:border-b-0 hover:bg-surface-raised">
                        <td class="px-4 py-3 text-muted">{{ \Illuminate\Support\Carbon::parse($p['created_at'])->format('j M Y H:i') }}</td>
                        <td class="px-4 py-3 text-body">{{ str_replace('_', ' ', $p['purpose']) }}</td>
                        <td class="px-4 py-3 text-body">{{ $p['payable_type'] }} #{{ $p['payable_id'] }}</td>
                        <td class="px-4 py-3 text-body">{{ $p['member_id'] ?? 'Guest' }}</td>
                        <td class="px-4 py-3 text-right text-cream">{{ \Shared\Money\Money::format((int) ($p['amount_minor']), $p['currency']) }}</td>
                        <td class="px-4 py-3 text-body">{{ $p['channel'] }}</td>
                        <td class="px-4 py-3 text-body">{{ ucfirst($p['status']) }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.payments.show', $p['id']) }}" class="text-xs font-semibold uppercase tracking-wider text-gold hover:text-gold-bright">Open</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-muted">No payments here.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($page['meta']['next_cursor'])
        <a class="mt-4 inline-block text-xs font-semibold uppercase tracking-wider text-gold hover:text-gold-bright"
           href="{{ route('admin.payments.index', array_filter(['status' => $filters['status'] ?? null, 'purpose' => $filters['purpose'] ?? null, 'cursor' => $page['meta']['next_cursor']])) }}">Older</a>
    @endif
</x-admin.shell>
