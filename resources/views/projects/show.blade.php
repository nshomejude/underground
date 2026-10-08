@php
    $f = $project['funding'];
    $money = fn (int $v) => \Shared\Money\Money::format($v, $f['currency']);
    $statusTone = ['fundraising' => 'info', 'funded' => 'success', 'in_progress' => 'warning', 'completed' => 'success', 'cancelled' => 'danger'][$project['status']] ?? 'neutral';
@endphp
<x-layout :title="$project['title']">
    @vite('resources/css/fx/directory.css')
    <div class="fx-directory-theme">
    <section class="mx-auto flex max-w-6xl flex-col gap-10 px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
        <div class="flex flex-col gap-4">
            <a href="{{ route('projects') }}" class="text-xs font-semibold uppercase tracking-widest text-gold">&larr; Projects</a>
            <x-section-heading tag="h1" :eyebrow="$project['sector']">{{ $project['title'] }}</x-section-heading>
            <div class="flex flex-wrap items-center gap-3 text-sm text-body">
                <x-status-badge :label="ucfirst(str_replace('_', ' ', $project['status']))" :tone="$statusTone" />
                @if ($project['region'])<span>{{ $project['region'] }}</span>@endif
                @if ($project['start_date'])<span>{{ $project['start_date'] }} &rarr; {{ $project['end_date'] ?? '…' }}</span>@endif
            </div>
            <p class="max-w-3xl text-base leading-relaxed text-body">{{ $project['summary'] }}</p>
        </div>

        {{-- Funding --}}
        <div class="flex flex-col gap-4 border border-border p-6" aria-label="Funding progress">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-gold">Raised</p>
                    <p class="font-serif text-3xl text-cream" data-testid="raised">{{ $money($f['raised_minor']) }}</p>
                    @if ($f['goal_minor'])<p class="text-sm text-body">of {{ $money($f['goal_minor']) }} goal &middot; {{ $money($f['remaining_minor']) }} remaining</p>@endif
                </div>
                <p class="font-serif text-4xl text-gold">{{ $f['percent_funded'] }}%</p>
            </div>
            <div class="h-3 w-full bg-surface" role="progressbar" aria-valuenow="{{ $f['percent_funded'] }}" aria-valuemin="0" aria-valuemax="100">
                <div class="h-3 bg-gold" style="width: {{ $f['percent_funded'] }}%"></div>
            </div>
            <div class="grid grid-cols-2 gap-4 text-sm text-body sm:grid-cols-4">
                <div><span class="block text-muted">Contributors</span>{{ $project['contributors_count'] }}</div>
                <div><span class="block text-muted">Spent</span>{{ $money($f['spent_minor']) }}</div>
                <div><span class="block text-muted">Balance</span>{{ $money($f['balance_minor']) }}</div>
                <div>
                    @if (in_array($project['status'], ['fundraising', 'funded', 'in_progress'], true))
                        <x-button variant="primary" href="{{ route('projects.contribute', $project['slug']) }}">Contribute</x-button>
                    @endif
                </div>
            </div>
        </div>

        @if ($project['kpis'])
            <div class="flex flex-col gap-4">
                <h2 class="font-serif text-2xl text-cream">Goals &amp; KPIs</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($project['kpis'] as $kpi)
                        <div class="flex flex-col gap-2 border border-border p-4">
                            <p class="text-sm font-semibold text-cream">{{ $kpi['name'] }}</p>
                            <p class="text-sm text-body">{{ rtrim(rtrim(number_format($kpi['actual'], 2, '.', ' '), '0'), '.') }} / {{ rtrim(rtrim(number_format($kpi['target'], 2, '.', ' '), '0'), '.') }} {{ $kpi['unit'] }}</p>
                            <div class="h-2 w-full bg-surface"><div class="h-2 bg-gold" style="width: {{ $kpi['progress_percent'] }}%"></div></div>
                            <p class="text-xs text-muted">{{ $kpi['progress_percent'] }}% @if ($kpi['as_of']) &middot; as of {{ $kpi['as_of'] }} @endif</p>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @php $b = $project['beneficiaries']; @endphp
        @if ($b['categories'] || $b['regions'] || $b['named'])
            <div class="flex flex-col gap-4">
                <h2 class="font-serif text-2xl text-cream">Beneficiaries</h2>
                <table class="w-full text-left text-sm text-body">
                    <thead><tr class="border-b border-border text-xs uppercase tracking-widest text-muted"><th class="py-2">Category</th><th>Planned</th><th>Actual</th></tr></thead>
                    <tbody>
                        @foreach (array_merge($b['categories'], $b['regions']) as $row)
                            <tr class="border-b border-border"><td class="py-2">{{ $row['label'] }}</td><td>{{ $row['planned'] }}</td><td>{{ $row['actual'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($b['named'])
                    <p class="text-sm text-body">Supported companies: {{ collect($b['named'])->pluck('name')->join(', ') }}</p>
                @endif
            </div>
        @endif

        @if ($project['milestones'])
            <div class="flex flex-col gap-3">
                <h2 class="font-serif text-2xl text-cream">Timeline</h2>
                <ol class="flex flex-col gap-2 border-l border-gold pl-4 text-sm text-body">
                    @foreach ($project['milestones'] as $m)
                        <li>{{ $m['completed_at'] ? '✓' : '○' }} <span class="text-cream">{{ $m['title'] }}</span> @if ($m['due_date'])<span class="text-muted">({{ $m['due_date'] }})</span>@endif</li>
                    @endforeach
                </ol>
            </div>
        @endif

        <div class="grid gap-10 lg:grid-cols-2">
            <div class="flex flex-col gap-4">
                <h2 class="font-serif text-2xl text-cream">How it was spent</h2>
                @forelse ($project['spending_by_category'] as $s)
                    <div class="flex justify-between border-b border-border py-2 text-sm text-body"><span>{{ $s['label'] }}</span><span>{{ $money($s['total_minor']) }}</span></div>
                @empty
                    <p class="text-sm text-muted">No expenses recorded yet.</p>
                @endforelse
                @foreach ($expenses as $e)
                    <div class="flex flex-col border-b border-border py-2 text-xs text-body">
                        <span>{{ $e['spent_on'] }} &middot; {{ $e['category_label'] }} &middot; {{ $money($e['amount_minor']) }}</span>
                        <span class="text-muted">{{ $e['description'] }} @if ($e['supplier']) &mdash; {{ $e['supplier'] }} @endif @if ($e['receipt_url']) &middot; <a class="text-gold" href="{{ $e['receipt_url'] }}">Receipt</a> @endif</span>
                    </div>
                @endforeach
            </div>
            <div class="flex flex-col gap-4">
                <h2 class="font-serif text-2xl text-cream">Contributions</h2>
                @forelse ($contributions as $c)
                    <div class="flex justify-between border-b border-border py-2 text-sm text-body"><span>{{ $c['contributor'] }}</span><span>{{ $money($c['amount_minor']) }}</span></div>
                @empty
                    <p class="text-sm text-muted">Be the first to contribute.</p>
                @endforelse
            </div>
        </div>

        @if ($updates)
            <div class="flex flex-col gap-4">
                <h2 class="font-serif text-2xl text-cream">Updates &amp; reports</h2>
                @foreach ($updates as $u)
                    <article class="flex flex-col gap-2 border-b border-border pb-4">
                        <p class="text-xs text-muted">{{ \Illuminate\Support\Carbon::parse($u['published_at'])->toFormattedDateString() }}</p>
                        <h3 class="font-serif text-lg text-cream">{{ $u['title'] }}</h3>
                        <p class="whitespace-pre-line text-sm leading-relaxed text-body">{{ $u['body'] }}</p>
                        @foreach ($u['attachments'] as $a)
                            <a href="{{ $a['url'] }}" class="text-xs text-gold">{{ $a['name'] }}</a>
                        @endforeach
                    </article>
                @endforeach
            </div>
        @endif
    </section>
    </div>
</x-layout>
