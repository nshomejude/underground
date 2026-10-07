@php
    $others = array_values(array_filter($data['beneficiaries'], fn ($b) => ! $b['is_residual']));
    $residual = collect($data['beneficiaries'])->firstWhere('is_residual', true);
@endphp
<x-admin.shell title="Règles de partage" eyebrow="Partage des revenus" description="Pourcentage revenant à chaque bénéficiaire, par motif de paiement. {{ $residual['name'] ?? 'FECAPME' }} reçoit le reste.">
    <x-slot:actions>
        <x-button href="{{ route('admin.finance.revenue-share.index') }}">Tableau de bord</x-button>
    </x-slot:actions>

    @include('admin.finance._nav')

    <section class="mb-8">
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wider text-muted">Versions</h2>
        @include('admin.finance._table', [
            'columns' => ['purpose_label' => 'Motif', 'effective_from' => 'En vigueur au', 'split' => 'Répartition', 'status' => 'Statut', 'reason' => 'Motif du changement'],
            'rows' => array_map(fn ($r) => array_merge($r, [
                'purpose_label' => ($purposes[$r['purpose']] ?? $r['purpose']).' ('.$r['purpose'].')',
                'split' => collect($r['shares'])->map(fn ($bp, $code) => $code.' '.\Domain\RevenueSharing\SplitCalculator::bpToPercent($bp).' %')->implode(' / '),
                'status' => ['current' => 'en vigueur', 'scheduled' => 'programmée', 'superseded' => 'remplacée'][$r['status']],
            ]), $data['rules']),
        ])
        <p class="mt-2 text-xs text-muted">Une règle n'est jamais modifiée : on en ajoute une nouvelle version. Chaque répartition conserve la règle et le pourcentage appliqués.</p>
    </section>

    <section>
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wider text-muted">Nouvelle version</h2>
        <form method="POST" action="{{ route('admin.finance.revenue-share.rules.store') }}" class="grid max-w-3xl gap-3 sm:grid-cols-2">
            @csrf
            <x-admin.field name="purpose" label="Motif (identifiant, ex. dues)" :value="old('purpose')" />
            <x-admin.field name="effective_from" label="En vigueur à partir du" type="date" :value="old('effective_from', now()->format('Y-m-d'))" />
            @foreach ($others as $b)
                <x-admin.field name="shares[{{ $b['code'] }}]" errorKey="shares.{{ $b['code'] }}" label="% {{ $b['name'] }}" :value="old('shares.'.$b['code'])" />
            @endforeach
            <x-admin.field name="reason" label="Justification (auditée)" :value="old('reason')" />
            <div class="sm:col-span-2"><x-button type="submit" variant="primary">Enregistrer la règle</x-button></div>
        </form>
    </section>
</x-admin.shell>
