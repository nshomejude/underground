@php
    $fmt = fn (?int $v) => $v === null ? 'Fewer than '.$stats['k'] : number_format($v);
    $money = fn (int $v) => number_format($v).' '.$stats['projects']['currency'];
@endphp
<x-layout title="Transparency" description="Aggregated, anonymised figures about FECAPME membership, governance and project funding.">
    @vite('resources/css/fx/directory.css')
    <div class="fx-directory-theme">
    <section class="mx-auto flex max-w-4xl flex-col gap-12 px-4 py-16 sm:px-6 lg:px-8 lg:py-24">
        <div class="flex flex-col gap-3">
            <x-section-heading tag="h1" eyebrow="Open data">Transparency</x-section-heading>
            <p class="text-sm leading-relaxed text-body">
                Aggregated figures only. To protect members, any group with fewer than {{ $stats['k'] }} members is
                combined into &ldquo;Other&rdquo; and its count withheld when it is still too small.
                @if ($stats['as_of']) Figures as of {{ \Illuminate\Support\Carbon::parse($stats['as_of'])->format('j F Y') }}. @endif
            </p>
        </div>

        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([
                'Members' => $fmt($stats['members']['total']),
                'Motions decided' => number_format($stats['governance']['motions_decided']),
                'Average turnout' => $stats['governance']['average_turnout_percent'].'%',
                'Connections this year' => number_format($stats['network']['connections_this_year']),
            ] as $label => $value)
                <div class="flex flex-col gap-1 border border-hairline p-4">
                    <dt class="text-xs uppercase tracking-wide text-muted">{{ $label }}</dt>
                    <dd class="text-2xl text-cream tabular-nums">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>

        @foreach (['by_tier' => 'Members by tier', 'by_region' => 'Members by region', 'by_sector' => 'Members by sector'] as $key => $heading)
            <div class="flex flex-col gap-4">
                <x-section-heading>{{ $heading }}</x-section-heading>
                @if ($stats['members'][$key] === [])
                    <p class="text-sm text-muted">Not enough data yet.</p>
                @else
                    <table class="w-full text-left text-sm">
                        <tbody>
                            @foreach ($stats['members'][$key] as $row)
                                <tr class="border-b border-hairline"><td class="py-2 text-body">{{ $row['label'] }}</td><td class="py-2 text-right text-cream tabular-nums">{{ $fmt($row['count']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endforeach

        <div class="flex flex-col gap-4">
            <x-section-heading>Project funding this year</x-section-heading>
            <p class="text-sm text-body">Contributions received: <strong class="text-cream">{{ $money($stats['projects']['contributions_this_year_minor']) }}</strong>. Expenses recorded: <strong class="text-cream">{{ $money($stats['projects']['expenses_this_year_minor']) }}</strong>.</p>
            <p class="text-xs text-muted">Machine-readable: <a class="underline" href="{{ url('/api/v1/transparency') }}">/api/v1/transparency</a></p>
        </div>
    </section>
    </div>
</x-layout>
