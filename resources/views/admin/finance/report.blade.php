<x-admin.shell :title="$report['title']" eyebrow="Finance · États">
    <x-slot:actions>
        <x-button href="{{ route('admin.finance.reports.show', [$report['report']] + array_filter($input) + ['format' => 'csv']) }}">CSV</x-button>
        <x-button href="{{ route('admin.finance.reports.show', [$report['report']] + array_filter($input) + ['format' => 'print']) }}">{{ __('documents.print') }}</x-button>
    </x-slot:actions>

    @include('admin.finance._nav')

    <form method="GET" class="mb-6 flex flex-wrap items-end gap-3">
        @if ($report['report'] === 'budget-vs-actual')
            <x-admin.field name="year" label="Exercice" type="number" :value="$report['params']['year']" />
        @else
            @unless (in_array($report['report'], ['balance-sheet', 'cash-position'], true))
                <x-admin.field name="from" label="Du" type="date" :value="$report['params']['from'] ?? ''" />
            @endunless
            <x-admin.field name="to" label="Au" type="date" :value="$report['params']['to'] ?? ''" />
        @endif
        @if ($report['report'] === 'general-ledger')
            <x-admin.field name="account" label="Compte" :value="$report['params']['account'] ?? ''" />
        @endif
        <x-button type="submit">Afficher</x-button>
    </form>

    @include('admin.finance._table', ['columns' => $report['columns'], 'rows' => $report['rows'], 'totals' => $report['totals']])
</x-admin.shell>
