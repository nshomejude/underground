@php
    $money = fn ($v) => number_format((int) $v, 0, ',', ' ');
    $byCode = collect($summary['beneficiaries'])->keyBy('beneficiary');
    $fec = $byCode->firstWhere('is_residual', true);
    $ops = $byCode->get('opesware');
    $period = ['from' => $filters['from'], 'to' => $filters['to']];
@endphp
<x-admin.shell title="Partage des revenus" eyebrow="Finance" description="Ce qui revient à FECAPME et à Opesware Technologies, du {{ $filters['from'] }} au {{ $filters['to'] }}">
    <x-slot:actions>
        <x-button href="{{ route('admin.finance.revenue-share.rules') }}">Règles de partage</x-button>
        <x-button variant="primary" href="{{ route('admin.finance.revenue-share.statement', ['opesware'] + $period) }}">Relevé Opesware</x-button>
    </x-slot:actions>

    @include('admin.finance._nav')

    <form method="GET" class="mb-6 flex flex-wrap items-end gap-3">
        <x-admin.field name="from" label="Du" type="date" :value="$filters['from']" />
        <x-admin.field name="to" label="Au" type="date" :value="$filters['to']" />
        <x-button type="submit">Filtrer</x-button>
    </form>

    <section class="mb-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-5" aria-label="Totaux">
        @foreach ([
            ['Encaissé (net des remboursements)', $summary['net_collected_minor']],
            ['Part FECAPME', $fec['share_minor'] ?? 0],
            ['Part Opesware', $ops['share_minor'] ?? 0],
            ['Reversé à Opesware (période)', $ops['settled_minor'] ?? 0],
            ['Reste dû à Opesware', $ops['outstanding_minor'] ?? 0],
        ] as [$label, $value])
            <div class="rounded-adm border border-hairline bg-surface p-4 shadow-adm-xs">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-muted">{{ $label }}</p>
                <p class="mt-1 font-mono text-xl text-cream">{{ $money($value) }} <span class="text-xs text-muted">FCFA</span></p>
            </div>
        @endforeach
    </section>

    @if ($summary['unmapped_payments'] > 0)
        <p class="mb-6 rounded-adm border border-warning/40 px-4 py-2 text-sm text-warning" role="alert">
            {{ $summary['unmapped_payments'] }} paiement(s) avec un motif sans règle de partage : attribués à 100 % à FECAPME (« non mappé »). Ajoutez une règle si nécessaire.
        </p>
    @endif

    <div class="mb-8 grid gap-6 lg:grid-cols-2">
        <section>
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wider text-muted">Par type de frais</h2>
            @include('admin.finance._table', ['columns' => ['label' => 'Motif', 'payments' => 'Lignes', 'gross_minor' => 'Encaissé', 'fecapme_minor' => 'FECAPME', 'opesware_minor' => 'Opesware'], 'rows' => $summary['by_purpose']])
        </section>
        <section>
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wider text-muted">Par canal de paiement</h2>
            @include('admin.finance._table', ['columns' => ['label' => 'Canal', 'payments' => 'Lignes', 'gross_minor' => 'Encaissé', 'fecapme_minor' => 'FECAPME', 'opesware_minor' => 'Opesware'], 'rows' => $summary['by_channel']])
        </section>
    </div>

    <div class="mb-8 grid gap-6 lg:grid-cols-2">
        <section>
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wider text-muted">Enregistrer un reversement à Opesware</h2>
            <form method="POST" action="{{ route('admin.finance.revenue-share.settlements.store') }}" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-2">
                @csrf
                <input type="hidden" name="beneficiary" value="opesware">
                <x-admin.field name="amount_minor" label="Montant (FCFA)" type="number" :value="old('amount_minor')" />
                <x-admin.field name="settled_on" label="Date du virement" type="date" :value="old('settled_on', now()->format('Y-m-d'))" />
                <x-admin.field name="reference" label="Référence du virement" :value="old('reference')" />
                <x-admin.select-field name="method" label="Moyen" :options="array_combine($methods, array_map('strtoupper', $methods))" :value="old('method', 'bank')" />
                <x-admin.field name="notes" label="Notes" :required="false" :value="old('notes')" />
                <div class="flex flex-col gap-1.5">
                    <label for="proof" class="text-[13px] font-medium text-body">Justificatif (PDF/JPG/PNG)</label>
                    <input id="proof" name="proof" type="file" accept=".pdf,.jpg,.jpeg,.png" class="text-sm text-body">
                </div>
                <div class="sm:col-span-2"><x-button type="submit" variant="primary">Enregistrer le reversement</x-button></div>
            </form>
        </section>
        <section>
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wider text-muted">Derniers reversements</h2>
            @include('admin.finance._table', [
                'columns' => ['settled_on' => 'Date', 'beneficiary' => 'Bénéficiaire', 'method' => 'Moyen', 'reference' => 'Référence', 'amount_minor' => 'Montant'],
                'rows' => $settlements['data'],
                'link' => fn ($row) => $row['has_proof'] ? route('admin.finance.revenue-share.settlements.proof', $row['id']) : null,
            ])
        </section>
    </div>

    <section>
        <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-muted">Grand livre des répartitions</h2>
            <form method="GET" class="flex flex-wrap items-end gap-2">
                <input type="hidden" name="from" value="{{ $filters['from'] }}"><input type="hidden" name="to" value="{{ $filters['to'] }}">
                <x-admin.select-field name="purpose" label="Motif" :required="false" :options="['' => 'Tous'] + $purposes" :value="$filters['purpose'] ?? ''" />
                <x-admin.select-field name="channel" label="Canal" :required="false" :options="['' => 'Tous', 'mtn' => 'MTN', 'orange' => 'Orange', 'manual' => 'Manuel']" :value="$filters['channel'] ?? ''" />
                <x-admin.select-field name="unmapped" label="Non mappés" :required="false" :options="['' => 'Tous', '1' => 'Oui', '0' => 'Non']" :value="$filters['unmapped'] ?? ''" />
                <x-button type="submit">Filtrer</x-button>
                <x-button href="{{ route('admin.finance.revenue-share.allocations.csv', request()->query() + $period) }}">Export CSV</x-button>
            </form>
        </div>
        @include('admin.finance._table', [
            'columns' => ['intent_id' => 'Paiement', 'occurred_on' => 'Date', 'kind' => 'Type', 'purpose' => 'Motif', 'channel' => 'Canal', 'beneficiary' => 'Bénéficiaire', 'percent' => '%', 'gross_minor' => 'Brut', 'amount_minor' => 'Part', 'flag' => ''],
            'rows' => array_map(fn ($r) => $r + ['percent' => \Domain\RevenueSharing\SplitCalculator::bpToPercent($r['percent_bp']), 'flag' => $r['unmapped'] ? 'non mappé' : ''], $allocations['data']),
            'link' => fn ($row) => route('admin.payments.show', $row['intent_id']),
        ])
        @if ($allocations['meta']['has_more'])
            <p class="mt-3 text-sm"><a class="text-gold hover:text-gold-bright" href="{{ request()->fullUrlWithQuery(['cursor' => $allocations['meta']['next_cursor']]) }}">Suivant →</a></p>
        @endif
    </section>
</x-admin.shell>
