<x-admin.shell title="Member Benefits">
    @include('admin.benefits._nav')

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <nav class="flex flex-wrap gap-2" aria-label="Filter by status">
            @foreach (['' => 'All', 'draft' => 'Draft', 'published' => 'Published', 'paused' => 'Paused', 'archived' => 'Archived'] as $s => $label)
                <a href="{{ route('admin.benefits.index', $s === '' ? [] : ['status' => $s]) }}"
                   class="rounded-adm border px-3 py-1.5 text-xs uppercase tracking-wider {{ ($status ?? '') === $s ? 'border-gold text-gold' : 'border-hairline text-body hover:text-cream' }}">{{ $label }}</a>
            @endforeach
        </nav>
        <a href="{{ route('admin.benefits.create') }}" class="text-xs font-semibold uppercase tracking-wider text-gold hover:text-gold-bright">New benefit</a>
    </div>

    <div class="overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
        <table class="w-full min-w-[720px] border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-hairline bg-surface-raised/40 text-[11px] font-medium uppercase tracking-wider text-muted">
                    <th class="px-4 py-3">Benefit</th>
                    <th class="px-4 py-3">Partner</th>
                    <th class="px-4 py-3">Min tier</th>
                    <th class="px-4 py-3">Claimed</th>
                    <th class="px-4 py-3">Redeemed</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($benefits as $b)
                    <tr class="border-b border-hairline last:border-b-0 hover:bg-surface-raised">
                        <td class="px-4 py-3 text-cream">{{ $b->title }}<br><span class="text-xs text-muted">{{ $b->category }}</span></td>
                        <td class="px-4 py-3 text-body">{{ $b->partner->name }}</td>
                        <td class="px-4 py-3 text-body">{{ $b->min_tier_rank }}</td>
                        <td class="px-4 py-3 text-body tabular-nums">{{ $b->claimed_count }}{{ $b->total_limit ? ' / '.$b->total_limit : '' }}</td>
                        <td class="px-4 py-3 text-body tabular-nums">{{ $b->redeemed_count }}</td>
                        <td class="px-4 py-3 text-body">{{ ucfirst($b->status->value) }}</td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex justify-end gap-3">
                                <a href="{{ route('admin.benefits.edit', $b->id) }}" class="text-xs font-semibold uppercase tracking-wider text-gold hover:text-gold-bright">Edit</a>
                                @foreach (['published' => 'Publish', 'paused' => 'Pause', 'archived' => 'Archive'] as $to => $label)
                                    @if ($b->status->value !== $to && $b->status->value !== 'archived')
                                        <form method="POST" action="{{ route('admin.benefits.status', $b->id) }}">
                                            @csrf
                                            <input type="hidden" name="status" value="{{ $to }}">
                                            <button type="submit" class="text-xs font-semibold uppercase tracking-wider text-body hover:text-cream">{{ $label }}</button>
                                        </form>
                                    @endif
                                @endforeach
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-muted">No benefits yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $benefits->links() }}</div>
</x-admin.shell>
