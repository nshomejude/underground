<x-admin.shell title="Dues schedules">
    @if (session('status'))
        <p class="mb-4 rounded-adm border border-gold/40 px-4 py-3 text-sm text-cream" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <p class="mb-4 rounded-adm border border-red-500/40 px-4 py-3 text-sm text-cream" role="alert">{{ $errors->first() }}</p>
    @endif

    <p class="mb-4"><a href="{{ route('admin.dues.index') }}" class="text-xs font-semibold uppercase tracking-wider text-gold">&larr; Invoices</a></p>

    @php($input = 'block rounded-adm border border-hairline bg-surface px-2 py-1.5 text-sm text-cream')

    <form method="POST" action="{{ route('admin.dues.schedules.store') }}" class="mb-6 flex flex-wrap items-end gap-2 rounded-adm border border-hairline bg-surface p-4">
        @csrf
        <label class="text-xs text-muted">Tier
            <select name="tier_slug" class="{{ $input }}">
                @foreach ($tiers as $tier)<option value="{{ $tier }}">{{ $tier }}</option>@endforeach
            </select>
        </label>
        <label class="text-xs text-muted">Year <input name="year" type="number" value="{{ old('year', now()->year) }}" required class="{{ $input }} w-24"></label>
        <label class="text-xs text-muted">Amount (XAF) <input name="amount_minor" type="number" min="1" value="{{ old('amount_minor') }}" required class="{{ $input }} w-32"></label>
        <input type="hidden" name="currency" value="XAF">
        <label class="text-xs text-muted">Due date <input name="due_date" type="date" value="{{ old('due_date') }}" required class="{{ $input }}"></label>
        <label class="text-xs text-muted">Grace days <input name="grace_days" type="number" min="0" max="365" value="{{ old('grace_days', 30) }}" required class="{{ $input }} w-20"></label>
        <button class="rounded-adm border border-gold px-3 py-1.5 text-xs font-semibold uppercase tracking-wider text-gold">Add schedule</button>
    </form>

    <div class="overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
        <table class="w-full min-w-[860px] border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-hairline bg-surface-raised/40 text-[11px] font-medium uppercase tracking-wider text-muted">
                    <th class="px-4 py-3 font-semibold">Tier / year</th>
                    <th class="px-4 py-3 font-semibold">Amount, due date, grace</th>
                    <th class="px-4 py-3 font-semibold text-right">Delete</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($schedules as $s)
                    <tr class="border-b border-hairline last:border-b-0">
                        <td class="px-4 py-3 text-cream">{{ $s->tier_slug }} &middot; {{ $s->year }}</td>
                        <td class="px-4 py-3">
                            <form method="POST" action="{{ route('admin.dues.schedules.update', $s->id) }}" class="flex flex-wrap items-end gap-2">
                                @csrf @method('PUT')
                                <input type="hidden" name="tier_slug" value="{{ $s->tier_slug }}">
                                <input type="hidden" name="year" value="{{ $s->year }}">
                                <input type="hidden" name="currency" value="{{ $s->currency }}">
                                <input name="amount_minor" type="number" min="1" value="{{ $s->amount_minor }}" aria-label="Amount" class="{{ $input }} w-32">
                                <input name="due_date" type="date" value="{{ $s->due_date->format('Y-m-d') }}" aria-label="Due date" class="{{ $input }}">
                                <input name="grace_days" type="number" min="0" max="365" value="{{ $s->grace_days }}" aria-label="Grace days" class="{{ $input }} w-20">
                                <button class="text-xs font-semibold uppercase tracking-wider text-gold">Save</button>
                            </form>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('admin.dues.schedules.destroy', $s->id) }}" onsubmit="return confirm('Delete this schedule?');">
                                @csrf @method('DELETE')
                                <button class="text-xs font-semibold uppercase tracking-wider text-body hover:text-cream">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-4 py-6 text-center text-muted">No schedules yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-admin.shell>
