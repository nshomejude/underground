<x-admin.shell title="Network analytics" eyebrow="Member Network" description="Matchmaking funnel, match quality by score band, sectors, regions and response times.">
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3 text-sm">
        <label class="flex flex-col text-muted">From
            <input type="date" name="from" value="{{ $range['from'] }}" class="rounded-adm border border-hairline bg-surface px-2 py-1 text-cream">
        </label>
        <label class="flex flex-col text-muted">To
            <input type="date" name="to" value="{{ $range['to'] }}" class="rounded-adm border border-hairline bg-surface px-2 py-1 text-cream">
        </label>
        <label class="flex flex-col text-muted">Sector
            <select name="sector" class="rounded-adm border border-hairline bg-surface px-2 py-1 text-cream">
                <option value="">All</option>
                @foreach ($sectors as $slug => $label)
                    <option value="{{ $slug }}" @selected($filters['sector'] === $slug)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col text-muted">Region
            <input name="region" value="{{ $filters['region'] }}" maxlength="80" class="rounded-adm border border-hairline bg-surface px-2 py-1 text-cream">
        </label>
        <button class="rounded-adm border border-gold px-3 py-1.5 text-xs font-semibold uppercase tracking-wider text-gold">Apply</button>
        <a href="{{ route('admin.network.analytics.csv', request()->query()) }}" class="rounded-adm border border-hairline px-3 py-1.5 text-xs font-semibold uppercase tracking-wider text-body hover:text-cream">Download CSV</a>
    </form>

    <h2 class="mb-2 text-sm uppercase tracking-wider text-muted">Funnel</h2>
    <dl class="mb-6 grid gap-3 text-sm sm:grid-cols-3 lg:grid-cols-7">
        @foreach ([['Matches shown', $funnel['impressions']], ['Requests', $funnel['requests']], ['Accepted', $funnel['accepted']], ['Opportunities', $funnel['opportunities']], ['Responses', $funnel['responses']], ['Deals', $funnel['deals']], ['Won', $funnel['won']]] as [$label, $value])
            <div class="rounded-adm border border-hairline bg-surface px-4 py-3 shadow-adm-xs">
                <dt class="text-[11px] uppercase tracking-wider text-muted">{{ $label }}</dt>
                <dd class="text-lg text-cream">{{ number_format($value) }}</dd>
            </div>
        @endforeach
    </dl>
    <p class="mb-6 text-xs text-body">
        Value won:
        @forelse ($funnel['value_won'] as $currency => $amount) {{ number_format($amount) }} {{ $currency }}@if (! $loop->last), @endif @empty 0 @endforelse
        · Request rate {{ $conversion['request_rate'] !== null ? round($conversion['request_rate'] * 100, 1).'%' : '—' }}
        · Acceptance {{ $conversion['acceptance_rate'] !== null ? round($conversion['acceptance_rate'] * 100, 1).'%' : '—' }}
        · Win rate {{ $conversion['win_rate'] !== null ? round($conversion['win_rate'] * 100, 1).'%' : '—' }}
        · Median reply to requests {{ $response_times['connections']['median_hours'] ?? '—' }} h
        · Median decision on responses {{ $response_times['opportunities']['median_hours'] ?? '—' }} h
    </p>

    <h2 class="mb-2 text-sm uppercase tracking-wider text-muted">Match quality by score band</h2>
    <div class="mb-6 overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
        <table class="w-full min-w-[640px] border-collapse text-left text-sm">
            <thead><tr class="border-b border-hairline text-[11px] uppercase tracking-wider text-muted">
                <th class="px-4 py-2">Band</th><th class="px-4 py-2">Shown</th><th class="px-4 py-2">Requests</th><th class="px-4 py-2">Accepted</th><th class="px-4 py-2">Acceptance</th><th class="px-4 py-2">Rated</th><th class="px-4 py-2">Useful</th>
            </tr></thead>
            <tbody>
                @foreach ($quality as $band => $row)
                    <tr class="border-b border-hairline/60 text-body">
                        <td class="px-4 py-2 text-cream">{{ ucfirst($band) }}</td>
                        <td class="px-4 py-2">{{ $row['impressions'] }}</td>
                        <td class="px-4 py-2">{{ $row['requests'] }}</td>
                        <td class="px-4 py-2">{{ $row['accepted'] }}</td>
                        <td class="px-4 py-2">{{ $row['acceptance_rate'] !== null ? round($row['acceptance_rate'] * 100, 1).'%' : '—' }}</td>
                        <td class="px-4 py-2">{{ $row['rated'] }}</td>
                        <td class="px-4 py-2">{{ $row['useful_rate'] !== null ? round($row['useful_rate'] * 100, 1).'%' : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @foreach (['sectors' => 'By sector', 'regions' => 'By region'] as $key => $heading)
        <h2 class="mb-2 text-sm uppercase tracking-wider text-muted">{{ $heading }}</h2>
        <div class="mb-6 overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
            <table class="w-full min-w-[560px] border-collapse text-left text-sm">
                <thead><tr class="border-b border-hairline text-[11px] uppercase tracking-wider text-muted">
                    <th class="px-4 py-2">{{ $key === 'sectors' ? 'Sector' : 'Region' }}</th><th class="px-4 py-2">Opportunities</th><th class="px-4 py-2">Responses</th><th class="px-4 py-2">Won</th><th class="px-4 py-2">Value won</th>
                </tr></thead>
                <tbody>
                    @forelse ($breakdown[$key] as $row)
                        <tr class="border-b border-hairline/60 text-body">
                            <td class="px-4 py-2 text-cream">{{ $key === 'sectors' ? ($sectors[$row['key']] ?? $row['key']) : $row['key'] }}</td>
                            <td class="px-4 py-2">{{ $row['opportunities'] }}</td>
                            <td class="px-4 py-2">{{ $row['responses'] }}</td>
                            <td class="px-4 py-2">{{ $row['won'] }}</td>
                            <td class="px-4 py-2">@forelse ($row['value_won'] as $cur => $amount){{ number_format($amount) }} {{ $cur }} @empty — @endforelse</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-3 text-muted">No activity in this range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endforeach

    <h2 class="mb-2 text-sm uppercase tracking-wider text-muted">Weights in force</h2>
    <p class="mb-2 text-xs text-body">Tune these in <code>config/matchmaking.php</code> (or the MATCH_W_* / OPP_W_* env vars) using the band table above.</p>
    <div class="grid gap-3 text-xs text-body sm:grid-cols-2">
        @foreach ($weights as $kind => $set)
            <dl class="rounded-adm border border-hairline bg-surface px-4 py-3">
                <dt class="mb-1 uppercase tracking-wider text-muted">{{ ucfirst($kind) }} matching</dt>
                @foreach ($set as $signal => $points)
                    <dd>{{ str_replace('_', ' ', $signal) }}: <span class="text-cream">{{ $points }}</span></dd>
                @endforeach
            </dl>
        @endforeach
    </div>
</x-admin.shell>
