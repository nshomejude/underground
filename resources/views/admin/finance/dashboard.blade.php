<x-admin.shell title="Finance" eyebrow="Comptabilité" description="Plan comptable actif : {{ strtoupper($chart) }}">
    <x-slot:actions>
        <x-button variant="primary" href="{{ route('admin.finance.entries.create') }}">Nouvelle écriture</x-button>
    </x-slot:actions>

    @include('admin.finance._nav')

    <div class="grid gap-6 lg:grid-cols-2">
        <section>
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wider text-muted">Trésorerie</h2>
            @include('admin.finance._table', ['columns' => $cash['columns'], 'rows' => $cash['rows'], 'totals' => $cash['totals']])
        </section>
        <section>
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wider text-muted">Résultat de l'exercice en cours</h2>
            <dl class="grid grid-cols-2 gap-3 text-sm">
                <dt class="text-muted">Produits</dt><dd class="text-right font-mono text-cream">{{ \Shared\Money\Money::format((int) $income['totals']['revenue_minor']) }}</dd>
                <dt class="text-muted">Charges</dt><dd class="text-right font-mono text-cream">{{ \Shared\Money\Money::format((int) $income['totals']['expenses_minor']) }}</dd>
                <dt class="text-muted">Résultat</dt><dd class="text-right font-mono text-gold">{{ \Shared\Money\Money::format((int) $income['totals']['result_minor']) }}</dd>
                <dt class="text-muted">Lignes de relevé non rapprochées</dt><dd class="text-right font-mono text-cream">{{ $unmatched }}</dd>
            </dl>
            <h2 class="mb-3 mt-6 text-sm font-semibold uppercase tracking-wider text-muted">États</h2>
            <ul class="space-y-1 text-sm">
                @foreach ($reports as $slug => $label)
                    <li><a class="text-gold hover:text-gold-bright" href="{{ route('admin.finance.reports.show', $slug) }}">{{ $label }}</a></li>
                @endforeach
            </ul>
            <form method="GET" action="{{ route('admin.finance.exports.sage') }}" class="mt-6 flex flex-wrap items-end gap-3">
                <x-admin.field name="from" label="Du" type="date" :value="now()->startOfYear()->format('Y-m-d')" />
                <x-admin.field name="to" label="Au" type="date" :value="now()->format('Y-m-d')" />
                <x-button type="submit">Export comptable (Sage CSV)</x-button>
            </form>
        </section>
    </div>
</x-admin.shell>
