<x-admin.shell title="Company financials" eyebrow="Finance" description="Annual reports submitted by member companies, review queue and growth dashboards. Figures here are confidential.">
    <x-slot:actions>
        <a href="{{ route('admin.financials.export', array_filter($filters)) }}" class="rounded-adm border border-hairline px-3 py-2 text-xs font-semibold uppercase tracking-wider text-gold hover:text-gold-bright">Export CSV</a>
    </x-slot:actions>
    @php($input = 'rounded-adm border border-hairline bg-surface px-2 py-1 text-xs text-cream')
    @php($btn = 'rounded-adm bg-gold px-2 py-1 text-xs font-semibold uppercase tracking-wider text-ink')
    @php($fmt = fn ($v) => $v === null ? '-' : number_format((float) $v, 0, '.', ' '))

    @if (session('status'))<p class="mb-4 text-sm text-gold">{{ session('status') }}</p>@endif
    @error('note')<p class="mb-4 text-sm text-red-400">{{ $message }}</p>@enderror
    @error('status')<p class="mb-4 text-sm text-red-400">{{ $message }}</p>@enderror

    <form method="GET" action="{{ route('admin.financials.index') }}" class="mb-4 flex flex-wrap gap-2">
        <input type="number" name="year" value="{{ $filters['year'] }}" placeholder="Fiscal year" class="{{ $input }}" aria-label="Fiscal year">
        <select name="status" class="{{ $input }}" aria-label="Status"><option value="">All submitted</option>@foreach (['submitted', 'acknowledged', 'queried'] as $s)<option value="{{ $s }}" @selected($filters['status'] === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
        <select name="group_by" class="{{ $input }}" aria-label="Group by">@foreach (['sector' => 'Sector', 'region' => 'Region', 'size_band' => 'Size band', 'company' => 'Company'] as $k => $v)<option value="{{ $k }}" @selected($filters['group_by'] === $k)>{{ $v }}</option>@endforeach</select>
        <button class="{{ $btn }}" type="submit">Apply</button>
    </form>

    <section class="mb-8 rounded-adm border border-hairline bg-surface p-4">
        <h2 class="mb-2 text-sm font-semibold uppercase tracking-wider text-muted">Growth · {{ $growth['meta']['year'] }}</h2>
        <div class="text-gold">{{ $chart }}</div>
        <div class="overflow-x-auto">
            <table class="mt-3 w-full min-w-[720px] text-left text-sm">
                @if ($filters['group_by'] === 'company')
                    <thead><tr class="text-[11px] uppercase tracking-wider text-muted"><th class="py-1">Company</th><th>Revenue by year</th><th>Latest YoY</th><th>CAGR</th></tr></thead>
                    <tbody>@foreach ($growth['data'] as $c)
                        <tr class="border-t border-hairline"><td class="py-1">{{ $c['name'] }}</td><td>@foreach ($c['series'] as $p){{ $p['fiscal_year'] }}: {{ $fmt($p['revenue_minor']) }}@if (! $loop->last) · @endif @endforeach</td><td>{{ $c['latest_yoy_pct'] ?? '-' }}%</td><td>{{ $c['cagr_pct'] ?? '-' }}%</td></tr>
                    @endforeach</tbody>
                @else
                    <thead><tr class="text-[11px] uppercase tracking-wider text-muted"><th class="py-1">{{ $filters['group_by'] }}</th><th>Companies</th><th>Total revenue</th><th>Median revenue</th><th>Growth (pooled)</th><th>Median growth</th><th>Employees</th></tr></thead>
                    <tbody>@foreach ($growth['data'] as $b)
                        <tr class="border-t border-hairline"><td class="py-1">{{ $b['bucket'] }}</td><td>{{ $b['companies'] }}{{ ($b['companies'] ?? 0) < 5 ? ' (would be suppressed publicly)' : '' }}</td><td>{{ $fmt($b['revenue_total_minor'] ?? null) }}</td><td>{{ $fmt($b['revenue_median_minor'] ?? null) }}</td><td>{{ $b['revenue_growth_pct'] ?? '-' }}%</td><td>{{ $b['revenue_growth_median_pct'] ?? '-' }}%</td><td>{{ $fmt($b['employees_total'] ?? null) }}</td></tr>
                    @endforeach</tbody>
                @endif
            </table>
        </div>
    </section>

    <h2 class="mb-2 text-sm font-semibold uppercase tracking-wider text-muted">Submissions</h2>
    <div class="overflow-x-auto rounded-adm border border-hairline bg-surface">
        <table class="w-full min-w-[900px] text-left text-sm">
            <thead><tr class="border-b border-hairline text-[11px] uppercase tracking-wider text-muted"><th class="px-3 py-2">Company</th><th class="px-3 py-2">Year</th><th class="px-3 py-2">Revenue</th><th class="px-3 py-2">Profit</th><th class="px-3 py-2">Employees</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Review</th></tr></thead>
            <tbody>
                @forelse ($reports as $r)
                    <tr class="border-b border-hairline">
                        <td class="px-3 py-2">{{ $r['company_name'] }}</td>
                        <td class="px-3 py-2">{{ $r['fiscal_year'] }} <span class="text-xs text-muted">rev {{ $r['revision'] }}</span></td>
                        <td class="px-3 py-2">{{ $fmt($r['revenue_minor']) }} {{ $r['currency'] }}</td>
                        <td class="px-3 py-2">{{ $fmt($r['net_profit_minor']) }}</td>
                        <td class="px-3 py-2">{{ $r['employees'] ?? '-' }}</td>
                        <td class="px-3 py-2">{{ ucfirst($r['status']) }}@if ($r['review_note'])<br><span class="text-xs text-muted">{{ $r['review_note'] }}</span>@endif
                            @if ($r['has_attachment'])<br><a class="text-xs text-gold" href="{{ route('admin.financials.attachment', $r['id']) }}">Statements</a>@endif</td>
                        <td class="px-3 py-2">
                            @if ($r['status'] === 'submitted')
                                <form method="POST" action="{{ route('admin.financials.review', $r['id']) }}" class="flex flex-wrap gap-2">@csrf
                                    <input name="note" placeholder="Query note" class="{{ $input }}">
                                    <button class="{{ $btn }}" name="acknowledge" value="1">Acknowledge</button>
                                    <button class="{{ $btn }}" name="acknowledge" value="0">Query</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-3 py-3 text-muted">No submissions.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-admin.shell>
