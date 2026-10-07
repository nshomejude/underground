<x-admin.shell :title="'Écriture '.$entry['number']" eyebrow="Finance · Écritures" :description="$entry['description']">
    @include('admin.finance._nav')

    <dl class="mb-6 grid grid-cols-2 gap-2 text-sm md:grid-cols-4">
        <dt class="text-muted">Journal</dt><dd class="text-cream">{{ $entry['journal'] }}</dd>
        <dt class="text-muted">Date</dt><dd class="text-cream">{{ $entry['date'] }}</dd>
        <dt class="text-muted">Source</dt><dd class="font-mono text-xs text-body">{{ $entry['source_type'] }} / {{ $entry['source_id'] }}</dd>
        <dt class="text-muted">Référence</dt><dd class="text-body">{{ $entry['reference'] ?? '—' }}</dd>
        <dt class="text-muted">Total</dt><dd class="font-mono text-cream">{{ \Shared\Money\Money::format((int) ($entry['total_minor']), $entry['currency']) }}</dd>
        @if ($entry['reversal_of'])
            <dt class="text-muted">Contre-passe</dt><dd><a class="text-gold" href="{{ route('admin.finance.entries.show', $entry['reversal_of']) }}">#{{ $entry['reversal_of'] }}</a></dd>
        @endif
        @if ($entry['reversed_by'])
            <dt class="text-muted">Contre-passée par</dt><dd><a class="text-gold" href="{{ route('admin.finance.entries.show', $entry['reversed_by']) }}">#{{ $entry['reversed_by'] }}</a></dd>
        @endif
    </dl>

    @include('admin.finance._table', [
        'columns' => ['account_code' => 'Compte', 'account_name' => 'Intitulé', 'debit_minor' => 'Débit', 'credit_minor' => 'Crédit', 'project_id' => 'Projet', 'member_id' => 'Membre', 'memo' => 'Libellé'],
        'rows' => $entry['lines'],
        'totals' => [],
    ])

    @foreach ($entry['documents'] as $doc)
        <p class="mt-4 text-sm"><a class="text-gold" href="{{ route('admin.finance.documents.show', $doc['id']) }}">{{ $doc['kind'] === 'invoice' ? 'Facture' : 'Reçu' }} {{ $doc['number'] }}</a></p>
    @endforeach

    @if (! $entry['reversal_of'] && ! $entry['reversed_by'])
        <form method="POST" action="{{ route('admin.finance.entries.reverse', $entry['id']) }}" class="mt-8 flex flex-wrap items-end gap-3" onsubmit="return confirm('Contre-passer cette écriture ?');">
            @csrf
            <x-admin.field name="reason" label="Motif de la contre-passation" />
            <x-button type="submit">Contre-passer</x-button>
        </form>
    @endif
</x-admin.shell>
