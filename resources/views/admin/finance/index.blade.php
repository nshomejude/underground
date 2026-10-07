@php
    $config = [
        'entries' => ['Écritures', ['number' => 'Pièce', 'date' => 'Date', 'journal' => 'Journal', 'description' => 'Libellé', 'total_minor' => 'Montant', 'source_type' => 'Source'], fn ($r) => route('admin.finance.entries.show', $r['id'])],
        'accounts' => ['Plan comptable ('.strtoupper($chart).')', ['code' => 'Compte', 'name' => 'Intitulé', 'class' => 'Classe', 'type' => 'Type', 'is_active' => 'Actif'], null],
        'documents' => ['Factures et reçus', ['number' => 'Numéro', 'kind' => 'Type', 'issued_at' => 'Émis le', 'member_id' => 'Membre', 'amount_minor' => 'Montant', 'description' => 'Désignation'], fn ($r) => route('admin.finance.documents.show', $r['id'])],
        'statement-lines' => ['Relevés et rapprochement', ['id' => 'N°', 'source' => 'Source', 'txn_date' => 'Date', 'external_ref' => 'Référence', 'amount_minor' => 'Montant', 'description' => 'Libellé', 'matched_line_id' => 'Ligne rapprochée'], null],
        'budgets' => ['Budgets', ['label' => 'Budget', 'year' => 'Exercice', 'account_code' => 'Compte', 'project_id' => 'Projet', 'amount_minor' => 'Montant'], null],
        'periods' => ['Périodes', ['year' => 'Année', 'month' => 'Mois', 'status' => 'Statut', 'closed_at' => 'Clôturée le', 'closed_by' => 'Par'], null],
        'audit' => ['Journal d\'audit', ['created_at' => 'Date', 'action' => 'Action', 'subject_type' => 'Objet', 'subject_id' => 'Id', 'actor_id' => 'Acteur', 'data' => 'Détails'], null],
    ][$resource];
    $rows = array_map(fn ($r) => array_map(fn ($v) => is_bool($v) ? ($v ? 'oui' : 'non') : $v, $r), $page['data']);
@endphp
<x-admin.shell :title="$config[0]" eyebrow="Finance">
    <x-slot:actions>
        @if ($resource === 'entries')<x-button variant="primary" href="{{ route('admin.finance.entries.create') }}">Nouvelle écriture</x-button>@endif
    </x-slot:actions>

    @include('admin.finance._nav')

    @if ($resource === 'accounts')
        <form method="POST" action="{{ route('admin.finance.accounts.save') }}" class="mb-6 flex flex-wrap items-end gap-3">
            @csrf
            <x-admin.field name="code" label="Code" />
            <x-admin.field name="name" label="Intitulé" />
            <input type="hidden" name="is_active" value="0"><label class="flex items-center gap-2 text-sm text-body"><input type="checkbox" name="is_active" value="1" checked> Actif</label>
            <x-button type="submit">Enregistrer le compte</x-button>
        </form>
    @elseif ($resource === 'statement-lines')
        <div class="mb-6 grid gap-6 md:grid-cols-2">
            <form method="POST" action="{{ route('admin.finance.statements.import') }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
                @csrf
                <label class="flex flex-col gap-1.5 text-[13px] text-body">Source
                    <select name="source" class="rounded-adm border border-hairline bg-surface px-3 py-2 text-sm text-cream">@foreach ($sources as $s)<option>{{ $s }}</option>@endforeach</select>
                </label>
                <label class="flex flex-col gap-1.5 text-[13px] text-body">Relevé CSV (date,reference,description,amount)
                    <input type="file" name="file" accept=".csv,text/csv" required class="text-sm">
                </label>
                <x-button type="submit">Importer</x-button>
            </form>
            <form method="POST" action="{{ route('admin.finance.statements.reconcile') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <label class="flex flex-col gap-1.5 text-[13px] text-body">Source
                    <select name="source" class="rounded-adm border border-hairline bg-surface px-3 py-2 text-sm text-cream">@foreach ($sources as $s)<option>{{ $s }}</option>@endforeach</select>
                </label>
                <x-admin.field name="statement_line_id" label="Ligne de relevé (manuel)" type="number" :required="false" />
                <x-admin.field name="ledger_line_id" label="Ligne d'écriture" type="number" :required="false" />
                <x-button type="submit">Rapprocher</x-button>
            </form>
        </div>
    @elseif ($resource === 'budgets')
        <form method="POST" action="{{ route('admin.finance.budgets.set') }}" class="mb-6 flex flex-wrap items-end gap-3">
            @csrf
            <x-admin.field name="year" label="Exercice" type="number" :value="now()->year" />
            <x-admin.field name="label" label="Libellé" />
            <x-admin.field name="account_code" label="Compte (préfixe)" :required="false" />
            <x-admin.field name="project_id" label="Projet" type="number" :required="false" />
            <x-admin.field name="amount_minor" label="Montant" type="number" />
            <x-button type="submit">Enregistrer</x-button>
        </form>
        <p class="mb-4 text-sm"><a class="text-gold" href="{{ route('admin.finance.reports.show', 'budget-vs-actual') }}">Budget / réalisé →</a></p>
    @elseif ($resource === 'periods')
        <form method="POST" action="{{ route('admin.finance.periods.close') }}" class="mb-6 flex flex-wrap items-end gap-3" onsubmit="return confirm('La clôture est définitive. Continuer ?');">
            @csrf
            <x-admin.field name="year" label="Année" type="number" :value="now()->year" />
            <x-admin.field name="month" label="Mois (vide = exercice entier)" type="number" :required="false" />
            <x-button type="submit">Clôturer</x-button>
        </form>
    @endif

    @include('admin.finance._table', ['columns' => $config[1], 'rows' => $rows, 'totals' => [], 'link' => $config[2]])

    @if ($page['meta']['next_cursor'])
        <p class="mt-4 text-sm"><a class="text-gold" href="{{ request()->fullUrlWithQuery(['cursor' => $page['meta']['next_cursor']]) }}">Suivant →</a></p>
    @endif
</x-admin.shell>
