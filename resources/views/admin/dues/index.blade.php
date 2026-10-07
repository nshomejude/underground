<x-admin.shell title="Dues">
    @if (session('status'))
        <p class="mb-4 rounded-adm border border-gold/40 px-4 py-3 text-sm text-cream" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <p class="mb-4 rounded-adm border border-red-500/40 px-4 py-3 text-sm text-cream" role="alert">{{ $errors->first() }}</p>
    @endif

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <form method="GET" action="{{ route('admin.dues.index') }}" class="flex flex-wrap items-end gap-2">
            <label class="text-xs text-muted">Year
                <input name="year" type="number" value="{{ $year }}" class="block w-24 rounded-adm border border-hairline bg-surface px-2 py-1.5 text-sm text-cream">
            </label>
            <label class="text-xs text-muted">Status
                <select name="status" class="block rounded-adm border border-hairline bg-surface px-2 py-1.5 text-sm text-cream">
                    <option value="">All</option>
                    @foreach (['issued', 'overdue', 'paid', 'waived'] as $s)
                        <option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
            </label>
            <button class="rounded-adm border border-hairline px-3 py-1.5 text-xs font-semibold uppercase tracking-wider text-body hover:text-cream">Filter</button>
        </form>
        <a href="{{ route('admin.dues.export', array_filter(['year' => $year, 'status' => $status])) }}" class="rounded-adm border border-hairline px-3 py-1.5 text-xs font-semibold uppercase tracking-wider text-gold">Export CSV</a>
        <a href="{{ route('admin.dues.schedules.index') }}" class="rounded-adm border border-hairline px-3 py-1.5 text-xs font-semibold uppercase tracking-wider text-gold">Schedules</a>
        <form method="POST" action="{{ route('admin.dues.issue') }}" class="flex items-end gap-2" onsubmit="return confirm('Issue invoices for this year to every approved member without one?');">
            @csrf
            <label class="text-xs text-muted">Issue year
                <input name="year" type="number" value="{{ $year ?? now()->year }}" required class="block w-24 rounded-adm border border-hairline bg-surface px-2 py-1.5 text-sm text-cream">
            </label>
            <button class="rounded-adm border border-gold px-3 py-1.5 text-xs font-semibold uppercase tracking-wider text-gold">Issue invoices</button>
        </form>
    </div>

    <div class="overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
        <table class="w-full min-w-[860px] border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-hairline bg-surface-raised/40 text-[11px] font-medium uppercase tracking-wider text-muted">
                    <th class="px-4 py-3 font-semibold">Number</th>
                    <th class="px-4 py-3 font-semibold">Member</th>
                    <th class="px-4 py-3 font-semibold">Amount</th>
                    <th class="px-4 py-3 font-semibold">Due</th>
                    <th class="px-4 py-3 font-semibold">Status</th>
                    <th class="px-4 py-3 font-semibold text-right">Waive</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($invoices as $invoice)
                    <tr class="border-b border-hairline last:border-b-0 hover:bg-surface-raised">
                        <td class="px-4 py-3 text-cream">{{ $invoice->number }}</td>
                        <td class="px-4 py-3 text-cream">{{ $invoice->user?->name }}<br><span class="text-xs text-body">{{ $invoice->user?->email }}</span></td>
                        <td class="px-4 py-3 text-body">{{ number_format($invoice->amount_minor, 0, '.', ' ') }} {{ $invoice->currency }}</td>
                        <td class="px-4 py-3 text-muted">{{ $invoice->due_date->format('j M Y') }}</td>
                        <td class="px-4 py-3 text-body">{{ ucfirst($invoice->displayStatus()) }}@if ($invoice->waived_reason)<br><span class="text-xs text-muted">{{ $invoice->waived_reason }}</span>@endif</td>
                        <td class="px-4 py-3 text-right">
                            @if ($invoice->status === 'issued')
                                <form method="POST" action="{{ route('admin.dues.waive', $invoice->id) }}" class="flex justify-end gap-2">
                                    @csrf
                                    <input name="reason" required minlength="5" placeholder="Reason" aria-label="Reason for waiving {{ $invoice->number }}" class="w-40 rounded-adm border border-hairline bg-surface px-2 py-1 text-xs text-cream">
                                    <button class="text-xs font-semibold uppercase tracking-wider text-gold hover:text-gold-bright">Waive</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-muted">No invoices here.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $invoices->links() }}</div>
</x-admin.shell>
