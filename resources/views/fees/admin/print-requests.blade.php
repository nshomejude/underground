<x-admin.shell title="Print requests">
    @if (session('status'))
        <p class="mb-4 rounded-adm border border-gold/40 px-4 py-3 text-sm text-cream" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <p class="mb-4 rounded-adm border border-red-500/40 px-4 py-3 text-sm text-cream" role="alert">{{ $errors->first() }}</p>
    @endif

    @php($input = 'block rounded-adm border border-hairline bg-surface px-2 py-1.5 text-sm text-cream')

    <form method="GET" action="{{ route('admin.print-requests.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <label class="text-xs text-muted">Status
            <select name="status" class="{{ $input }}">
                <option value="">All</option>
                @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected($filters['status'] === $s->value)>{{ $s->label() }}</option>@endforeach
            </select>
        </label>
        <label class="text-xs text-muted">Document
            <select name="document" class="{{ $input }}">
                <option value="">All</option>
                @foreach ($documents as $d)<option value="{{ $d->value }}" @selected($filters['document'] === $d->value)>{{ $d->label() }}</option>@endforeach
            </select>
        </label>
        <label class="text-xs text-muted">Hand-over
            <select name="delivery_method" class="{{ $input }}">
                <option value="">All</option>
                <option value="pickup" @selected($filters['delivery_method'] === 'pickup')>Pick-up</option>
                <option value="delivery" @selected($filters['delivery_method'] === 'delivery')>Delivery</option>
            </select>
        </label>
        <button class="rounded-adm border border-hairline px-3 py-1.5 text-xs font-semibold uppercase tracking-wider text-body">Filter</button>
        <a href="{{ route('admin.print-requests.export', array_filter($filters)) }}" class="rounded-adm border border-gold px-3 py-1.5 text-xs font-semibold uppercase tracking-wider text-gold">CSV</a>
        <a href="{{ route('admin.fees.index') }}" class="text-xs text-gold">Fees &rarr;</a>
    </form>

    <div class="overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
        <table class="w-full min-w-[980px] border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-hairline bg-surface-raised/40 text-[11px] font-medium uppercase tracking-wider text-muted">
                    <th class="px-4 py-3 font-semibold">#</th>
                    <th class="px-4 py-3 font-semibold">Document / option</th>
                    <th class="px-4 py-3 font-semibold">Amount</th>
                    <th class="px-4 py-3 font-semibold">Status</th>
                    <th class="px-4 py-3 font-semibold">Hand-over</th>
                    <th class="px-4 py-3 font-semibold">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($page['data'] as $r)
                    @php($status = \Domain\Fees\PrintRequestStatus::from($r->status))
                    <tr class="border-b border-hairline align-top last:border-b-0">
                        <td class="px-4 py-3 text-cream">{{ $r->id }}<br><span class="text-xs text-muted">member {{ $r->user_id }} &middot; {{ $r->created_at?->format('j M Y') }}</span></td>
                        <td class="px-4 py-3 text-body">{{ \Domain\Fees\PrintDocument::from($r->document)->label() }}@if ($r->document_ref) (#{{ $r->document_ref }})@endif<br><span class="text-xs text-muted">{{ $r->fee_code }}</span>
                            @if ($r->card_path)<br><a class="text-xs text-gold" href="{{ route('admin.print-requests.card', $r->id) }}">Card PDF</a>@endif
                        </td>
                        <td class="px-4 py-3 text-body">{{ \Shared\Money\Money::format($r->amount_minor, $r->currency) }}</td>
                        <td class="px-4 py-3 text-cream">{{ $status->label() }}</td>
                        <td class="px-4 py-3 text-body">{{ $r->delivery_method === 'delivery' ? 'Delivery: '.$r->delivery_address.' ('.$r->delivery_phone.')' : 'Pick-up at the office' }}</td>
                        <td class="px-4 py-3">
                            @php($targets = array_values(array_filter($status->next(), fn ($s) => in_array($s->value, \Domain\Fees\PrintRequestStatus::ADMIN_TARGETS, true)
                                && ! ($s->value === 'collected' && $r->delivery_method !== 'pickup') && ! ($s->value === 'delivered' && $r->delivery_method !== 'delivery'))))
                            @if ($targets !== [])
                                <form method="POST" action="{{ route('admin.print-requests.status', $r->id) }}" class="mb-2 flex flex-wrap gap-2">
                                    @csrf
                                    <select name="status" class="{{ $input }}">@foreach ($targets as $t)<option value="{{ $t->value }}">{{ $t->label() }}</option>@endforeach</select>
                                    <input name="note" placeholder="Note (optional)" class="{{ $input }} w-40">
                                    <button class="text-xs font-semibold uppercase tracking-wider text-gold">Update</button>
                                </form>
                            @endif
                            @if ($status->canBecome(\Domain\Fees\PrintRequestStatus::Refunded))
                                @can('finance')
                                    <form method="POST" action="{{ route('admin.print-requests.refund', $r->id) }}" class="flex flex-wrap gap-2" onsubmit="return confirm('Cancel and refund this request?');">
                                        @csrf
                                        <input name="reason" required minlength="5" placeholder="Refund reason" class="{{ $input }} w-40">
                                        <button class="text-xs font-semibold uppercase tracking-wider text-body hover:text-cream">Cancel &amp; refund</button>
                                    </form>
                                @endcan
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-muted">No print requests.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($page['meta']['next_cursor'] ?? null)
        <p class="mt-4"><a class="text-xs font-semibold uppercase tracking-wider text-gold" href="{{ route('admin.print-requests.index', array_filter(['cursor' => $page['meta']['next_cursor']] + $filters)) }}">Older &rarr;</a></p>
    @endif
</x-admin.shell>
