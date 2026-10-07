@php
    $m = $sections['membership']; $g = $sections['governance']; $n = $sections['network']; $f = $sections['finance']; $a = $sections['api'];
    $pct = fn (int $bp) => number_format($bp / 100, 1).'%';
    $money = fn (int $minor) => number_format($minor).' '.$f['currency'];
    $panel = 'rounded-adm border border-hairline bg-surface p-5 shadow-adm-xs';
    $h2 = 'mb-3 flex items-center justify-between text-sm font-semibold uppercase tracking-wider text-cream';
    $csv = fn (string $section) => route('admin.analytics.export', ['section' => $section, 'from' => $from, 'to' => $to]);
@endphp
<x-admin.shell title="Analytics">
    @include('admin.benefits._nav')

    <form method="GET" class="mb-6 flex flex-wrap items-end gap-3">
        <x-admin.field name="from" label="From" type="date" :value="$from" />
        <x-admin.field name="to" label="To" type="date" :value="$to" />
        <x-button variant="primary" type="submit">Apply</x-button>
        <span class="text-xs text-muted">Rolled up nightly{{ $m['as_of'] ? ', membership as of '.$m['as_of'] : '' }}. Public view: <a class="underline" href="{{ route('transparency') }}">/transparency</a></span>
    </form>

    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-admin.stat-card label="Members" :value="number_format($m['summary']['members'])" icon="users" />
        <x-admin.stat-card label="New members in range" :value="number_format($m['summary']['new_members'])" icon="user" tone="success" />
        <x-admin.stat-card label="Average motion turnout" :value="$pct($g['summary']['average_turnout_bp'])" icon="check-circle" tone="info" />
        <x-admin.stat-card label="Dues collection rate" :value="$pct($f['summary']['dues_collection_rate_bp'])" icon="credit-card" tone="warning" />
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="{{ $panel }} lg:col-span-2">
            <h2 class="{{ $h2 }}">Membership growth <a class="text-xs text-gold" href="{{ $csv('membership') }}">CSV</a></h2>
            <x-analytics.line-chart :series="['members' => $m['series']['members']]" label="Members over time" cumulative />
            <x-analytics.line-chart :series="['new_members' => $m['series']['new_members']]" label="New members per day" :height="110" />
        </section>
        <section class="{{ $panel }}">
            <h2 class="{{ $h2 }}">Tier mix</h2>
            <x-analytics.bars :buckets="$m['breakdowns']['tier']" />
        </section>
        <section class="{{ $panel }}">
            <h2 class="{{ $h2 }}">Cameroon regions</h2>
            <x-analytics.bars :buckets="$m['breakdowns']['region']" />
        </section>
        <section class="{{ $panel }} lg:col-span-2">
            <h2 class="{{ $h2 }}">Sectors</h2>
            <x-analytics.bars :buckets="$m['breakdowns']['sector']" />
        </section>

        <section class="{{ $panel }} lg:col-span-2">
            <h2 class="{{ $h2 }}">Governance participation <a class="text-xs text-gold" href="{{ $csv('governance') }}">CSV</a></h2>
            <p class="mb-3 text-xs text-muted">{{ $g['summary']['motions'] }} motions &middot; {{ number_format($g['summary']['votes']) }} votes &middot; {{ $g['summary']['proposals'] }} proposals &middot; {{ $g['summary']['petition_signatures'] }} petition signatures</p>
            <x-analytics.line-chart :series="$g['series']" label="Votes and motions per day" :height="120" />
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[560px] text-left text-sm">
                    <thead><tr class="text-[11px] uppercase tracking-wider text-muted"><th class="py-2">Motion</th><th>Status</th><th>Votes</th><th>Eligible</th><th>Turnout</th></tr></thead>
                    <tbody>
                        @forelse ($g['table'] as $row)
                            <tr class="border-t border-hairline"><td class="py-2 text-cream">{{ $row['title'] }}</td><td class="text-body">{{ $row['status'] }}</td><td class="tabular-nums">{{ $row['votes_cast'] }}</td><td class="tabular-nums">{{ $row['eligible_voters'] }}</td><td class="tabular-nums">{{ $pct($row['turnout_bp']) }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="py-3 text-muted">No motions in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="{{ $panel }}">
            <h2 class="{{ $h2 }}">Matchmaking <a class="text-xs text-gold" href="{{ $csv('network') }}">CSV</a></h2>
            <p class="mb-3 text-xs text-muted">{{ $n['summary']['requests'] }} requests &middot; {{ $pct($n['summary']['acceptance_rate_bp']) }} accepted &middot; {{ $n['summary']['opportunities'] }} opportunities, {{ $n['summary']['opportunities_won'] }} won</p>
            <x-analytics.line-chart :series="$n['series']" label="Connection requests per day" :height="120" />
        </section>
        <section class="{{ $panel }}">
            <h2 class="{{ $h2 }}">API usage <a class="text-xs text-gold" href="{{ $csv('api') }}">CSV</a></h2>
            <p class="mb-3 text-xs text-muted">{{ number_format($a['summary']['requests']) }} requests &middot; {{ number_format($a['summary']['errors']) }} errors</p>
            <x-analytics.line-chart :series="$a['series']" label="API requests per day" :height="120" />
        </section>

        <section class="{{ $panel }} lg:col-span-2">
            <h2 class="{{ $h2 }}">Dues, payments &amp; project funding <a class="text-xs text-gold" href="{{ $csv('finance') }}">CSV</a></h2>
            <dl class="mb-4 grid gap-3 text-sm sm:grid-cols-3">
                @foreach ([
                    'Payments collected' => $money($f['summary']['payments_amount_minor']).' ('.$f['summary']['payments'].')',
                    'Refunds' => $money($f['summary']['refunds_amount_minor']),
                    'Dues invoiced / paid' => $money($f['summary']['dues_issued_minor']).' / '.$money($f['summary']['dues_paid_minor']),
                    'Project contributions' => $money($f['summary']['project_contributions_minor']).' ('.$f['summary']['project_contributions'].')',
                    'Project expenses' => $money($f['summary']['project_expenses_minor']),
                    'Plans activated · benefits claimed / redeemed' => $f['summary']['plan_activations'].' · '.$f['summary']['benefits_claimed'].' / '.$f['summary']['benefits_redeemed'],
                ] as $label => $value)
                    <div><dt class="text-[11px] uppercase tracking-wider text-muted">{{ $label }}</dt><dd class="text-cream tabular-nums">{{ $value }}</dd></div>
                @endforeach
            </dl>
            <x-analytics.line-chart :series="$f['series']" label="Payments, dues and contributions per day" :height="140" />
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div><h3 class="mb-2 text-xs uppercase tracking-wider text-muted">Payments by channel</h3><x-analytics.bars :buckets="$f['breakdowns']['payments_by_channel']" /></div>
                <div><h3 class="mb-2 text-xs uppercase tracking-wider text-muted">Contributions by project</h3><x-analytics.bars :buckets="$f['breakdowns']['contributions_by_project']" /></div>
            </div>
        </section>
    </div>
</x-admin.shell>
