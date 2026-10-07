<x-admin.shell title="Investments" eyebrow="Members" description="Moderate funding rounds, approve verified investors and review data-room activity.">
    <x-slot:actions>
        <a href="{{ route('admin.financials.index') }}" class="rounded-adm border border-hairline px-3 py-2 text-xs font-semibold uppercase tracking-wider text-gold hover:text-gold-bright">Financials</a>
    </x-slot:actions>
    @php($input = 'rounded-adm border border-hairline bg-surface px-2 py-1 text-xs text-cream')
    @php($btn = 'rounded-adm bg-gold px-2 py-1 text-xs font-semibold uppercase tracking-wider text-ink')

    @if (session('status'))<p class="mb-4 text-sm text-gold">{{ session('status') }}</p>@endif

    <h2 class="mb-2 text-sm font-semibold uppercase tracking-wider text-muted">Investor applications</h2>
    <form method="GET" class="mb-2 flex gap-2 text-xs">
        <select name="investors" class="{{ $input }}" aria-label="Investor status"><option value="">All</option>@foreach (['pending', 'approved', 'rejected'] as $s)<option value="{{ $s }}" @selected($investorStatus === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
        <button class="{{ $btn }}" type="submit">Filter</button>
    </form>
    <div class="mb-8 overflow-x-auto rounded-adm border border-hairline bg-surface">
        <table class="w-full min-w-[720px] text-left text-sm">
            <thead><tr class="border-b border-hairline text-[11px] uppercase tracking-wider text-muted"><th class="px-4 py-2">User</th><th class="px-4 py-2">Organisation</th><th class="px-4 py-2">Status</th><th class="px-4 py-2">Decision</th></tr></thead>
            <tbody>
                @forelse ($investors as $p)
                    <tr class="border-b border-hairline">
                        <td class="px-4 py-2">{{ $p['name'] }}<br><span class="text-xs text-muted">{{ $p['email'] }}</span></td>
                        <td class="px-4 py-2">{{ $p['organisation'] }} <span class="text-xs text-muted">{{ \Infrastructure\Investment\Models\InvestorProfile::KINDS[$p['kind']] ?? $p['kind'] }}</span><br><span class="text-xs text-muted">{{ $p['bio'] }}</span></td>
                        <td class="px-4 py-2">{{ ucfirst($p['status']) }}</td>
                        <td class="px-4 py-2">
                            <form method="POST" action="{{ route('admin.investments.investors.review', $p['user_id']) }}" class="flex flex-wrap gap-2">@csrf
                                <input name="note" placeholder="Note" class="{{ $input }}">
                                <button class="{{ $btn }}" name="approve" value="1">Approve</button>
                                <button class="{{ $btn }}" name="approve" value="0">{{ $p['status'] === 'approved' ? 'Revoke' : 'Reject' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-3 text-muted">No applications.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="mb-2 text-sm font-semibold uppercase tracking-wider text-muted">Funding rounds</h2>
    <div class="mb-8 overflow-x-auto rounded-adm border border-hairline bg-surface">
        <table class="w-full min-w-[720px] text-left text-sm">
            <thead><tr class="border-b border-hairline text-[11px] uppercase tracking-wider text-muted"><th class="px-4 py-2">Round</th><th class="px-4 py-2">Company</th><th class="px-4 py-2">Amount</th><th class="px-4 py-2">Status</th><th class="px-4 py-2">Moderation</th></tr></thead>
            <tbody>
                @forelse ($opportunities as $o)
                    <tr class="border-b border-hairline">
                        <td class="px-4 py-2"><a href="{{ route('investments.show', $o['id']) }}" class="text-gold">{{ $o['title'] }}</a><br><span class="text-xs text-muted">{{ $o['interests'] }} interest(s)</span></td>
                        <td class="px-4 py-2">{{ $o['company']['name'] ?? '-' }}</td>
                        <td class="px-4 py-2">{{ \Shared\Money\Money::format((int) ($o['amount_sought_minor']), $o['currency']) }}</td>
                        <td class="px-4 py-2">{{ ucfirst($o['status']) }}{{ $o['is_hidden'] ? ' · hidden' : '' }}</td>
                        <td class="px-4 py-2">
                            <form method="POST" action="{{ route('admin.investments.moderate', $o['id']) }}" class="flex flex-wrap gap-2">@csrf
                                <input type="hidden" name="hidden" value="{{ $o['is_hidden'] ? 0 : 1 }}">
                                <input name="note" placeholder="Reason" value="{{ $o['moderation_note'] }}" class="{{ $input }}">
                                <button class="{{ $btn }}" type="submit">{{ $o['is_hidden'] ? 'Restore' : 'Hide' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-3 text-muted">No rounds yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="mb-2 text-sm font-semibold uppercase tracking-wider text-muted">Recent activity (data-room audit)</h2>
    <ul class="text-xs text-muted">
        @foreach ($activity as $a)<li>{{ $a->created_at }} · {{ $a->actor_name ?? 'system' }} · {{ $a->action }} @if ($a->opportunity_id) · round #{{ $a->opportunity_id }} @endif @if ($a->subject_type) · {{ $a->subject_type }} #{{ $a->subject_id }} @endif</li>@endforeach
    </ul>
</x-admin.shell>
