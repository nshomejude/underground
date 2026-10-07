<x-admin.shell title="Redemption Report">
    @include('admin.benefits._nav')

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <x-admin.field name="from" label="From" type="date" :value="$from" />
        <x-admin.field name="to" label="To" type="date" :value="$to" />
        <x-button variant="primary" type="submit">Apply</x-button>
        <a href="{{ route('admin.benefits.report', ['from' => $from, 'to' => $to, 'format' => 'csv']) }}" class="text-xs font-semibold uppercase tracking-wider text-gold hover:text-gold-bright">Download CSV</a>
    </form>

    <div class="overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
        <table class="w-full min-w-[600px] border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-hairline bg-surface-raised/40 text-[11px] font-medium uppercase tracking-wider text-muted">
                    <th class="px-4 py-3">Month</th>
                    <th class="px-4 py-3">Partner</th>
                    <th class="px-4 py-3">Claimed</th>
                    <th class="px-4 py-3">Redeemed</th>
                    <th class="px-4 py-3">Est. value delivered</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr class="border-b border-hairline last:border-b-0">
                        <td class="px-4 py-3 text-muted">{{ $r['month'] }}</td>
                        <td class="px-4 py-3 text-cream">{{ $r['partner'] }}</td>
                        <td class="px-4 py-3 tabular-nums text-body">{{ $r['claimed'] }}</td>
                        <td class="px-4 py-3 tabular-nums text-body">{{ $r['redeemed'] }}</td>
                        <td class="px-4 py-3 tabular-nums text-body">{{ \Shared\Money\Money::format((int) ($r['value_minor']), $r['currency']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-muted">No vouchers in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-admin.shell>
