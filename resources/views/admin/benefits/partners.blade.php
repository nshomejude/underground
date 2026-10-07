<x-admin.shell title="Benefit Partners">
    @include('admin.benefits._nav')

    <p class="mb-4"><a href="{{ route('admin.benefit-partners.create') }}" class="text-xs font-semibold uppercase tracking-wider text-gold hover:text-gold-bright">New partner</a></p>

    <div class="overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
        <table class="w-full min-w-[600px] border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-hairline bg-surface-raised/40 text-[11px] font-medium uppercase tracking-wider text-muted">
                    <th class="px-4 py-3">Partner</th>
                    <th class="px-4 py-3">Benefits</th>
                    <th class="px-4 py-3">Operator</th>
                    <th class="px-4 py-3">Active</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($partners as $p)
                    <tr class="border-b border-hairline last:border-b-0 hover:bg-surface-raised">
                        <td class="px-4 py-3 text-cream">{{ $p->name }}</td>
                        <td class="px-4 py-3 text-body tabular-nums">{{ $p->benefits_count }}</td>
                        <td class="px-4 py-3 text-body">{{ $p->user_id ? 'Linked' : 'None' }}</td>
                        <td class="px-4 py-3 text-body">{{ $p->is_active ? 'Yes' : 'No' }}</td>
                        <td class="px-4 py-3 text-right"><a href="{{ route('admin.benefit-partners.edit', $p->id) }}" class="text-xs font-semibold uppercase tracking-wider text-gold hover:text-gold-bright">Edit</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-muted">No partners yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $partners->links() }}</div>
</x-admin.shell>
