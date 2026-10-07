<x-admin.shell title="Payment Reconciliation">
    @if (session('status'))
        <p class="mb-4 rounded-adm border border-gold/40 bg-gold/10 p-3 text-sm text-cream" role="status">{{ session('status') }}</p>
    @endif

    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Filter by status">
        @foreach (['open', 'resolved', 'all'] as $s)
            <a href="{{ route('admin.payments.reconciliation', ['status' => $s]) }}"
               class="rounded-adm border px-3 py-1.5 text-xs font-semibold uppercase tracking-wider {{ $status === $s ? 'border-gold text-gold' : 'border-hairline text-body hover:text-cream' }}">{{ ucfirst($s) }}</a>
        @endforeach
    </nav>

    <div class="flex flex-col gap-4">
        @forelse ($page['data'] as $e)
            <div class="rounded-adm border border-hairline bg-surface p-5 shadow-adm-xs">
                <p class="text-sm text-cream"><strong>{{ str_replace('_', ' ', $e['kind']) }}</strong> &middot; {{ $e['provider'] }} &middot; {{ $e['created_at'] }}</p>
                @if ($e['intent_id'])
                    <p class="text-sm"><a class="text-gold underline" href="{{ route('admin.payments.show', $e['intent_id']) }}">{{ $e['intent_id'] }}</a></p>
                @endif
                <ul class="mt-2 text-xs text-body">
                    @foreach ($e['details'] as $k => $v)
                        <li>{{ str_replace('_', ' ', $k) }}: {{ is_scalar($v) || $v === null ? ($v ?? 'n/a') : json_encode($v) }}</li>
                    @endforeach
                </ul>
                @if ($e['status'] === 'open')
                    <form method="POST" action="{{ route('admin.payments.reconciliation.resolve', $e['id']) }}" class="mt-3 flex flex-col gap-3">
                        @csrf
                        <x-admin.textarea-field name="note" label="Resolution (what was done)" rows="2" />
                        <div><x-button variant="secondary" type="submit">Mark resolved</x-button></div>
                    </form>
                @else
                    <p class="mt-2 text-xs text-body">Resolved {{ $e['resolved_at'] }}: {{ $e['resolution_note'] }}</p>
                @endif
            </div>
        @empty
            <p class="text-center text-muted">Nothing to reconcile.</p>
        @endforelse
    </div>

    @if ($page['meta']['next_cursor'])
        <a class="mt-4 inline-block text-xs font-semibold uppercase tracking-wider text-gold" href="{{ route('admin.payments.reconciliation', ['status' => $status, 'cursor' => $page['meta']['next_cursor']]) }}">Older</a>
    @endif
</x-admin.shell>
