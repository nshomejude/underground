@php $money = fn ($v) => \Shared\Money\Money::format((int) $v); @endphp
<x-fx.document :title="__('documents.statement.title').' '.$statement['beneficiary']['name']" :back="$back" landscape>
    <p class="fx-documents-eyebrow">{{ __('documents.statement.title') }}</p>
    <h1 class="fx-documents-title">{{ $statement['beneficiary']['name'] }}</h1>
    <p class="fx-documents-muted">{{ __('documents.statement.period', ['from' => $statement['period']['from'], 'to' => $statement['period']['to']]) }} · FCFA · {{ __('documents.issued_on', ['date' => now()->format('d/m/Y H:i')]) }}</p>

    <dl class="fx-documents-meta">
        <div><dt>{{ __('documents.statement.opening') }}</dt><dd>{{ $money($statement['opening_minor']) }}</dd></div>
        <div><dt>{{ __('documents.statement.credit') }}</dt><dd>{{ $money($statement['allocated_minor']) }}</dd></div>
        <div><dt>{{ __('documents.statement.debit') }}</dt><dd>{{ $money($statement['settled_minor']) }}</dd></div>
        <div><dt>{{ __('documents.statement.balance') }}</dt><dd>{{ $money($statement['closing_minor']) }}</dd></div>
    </dl>

    <table class="fx-documents-table">
        <thead>
            <tr>
                <th>{{ __('documents.statement.date') }}</th>
                <th>{{ __('documents.statement.label') }}</th>
                <th class="n">{{ __('documents.statement.gross') }}</th>
                <th class="n">{{ __('documents.statement.credit') }}</th>
                <th class="n">{{ __('documents.statement.debit') }}</th>
                <th class="n">{{ __('documents.statement.balance') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr><td>{{ $statement['period']['from'] }}</td><td>{{ __('documents.statement.opening') }}</td><td></td><td></td><td></td><td class="n">{{ $money($statement['opening_minor']) }}</td></tr>
            @foreach ($statement['lines'] as $line)
                <tr>
                    <td>{{ $line['date'] }}</td><td>{{ $line['description'] }}</td>
                    <td class="n">{{ $line['gross_minor'] ? $money($line['gross_minor']) : '' }}</td>
                    <td class="n">{{ $line['credit_minor'] ? $money($line['credit_minor']) : '' }}</td>
                    <td class="n">{{ $line['debit_minor'] ? $money($line['debit_minor']) : '' }}</td>
                    <td class="n">{{ $money($line['balance_minor']) }}</td>
                </tr>
            @endforeach
            <tr class="tot"><td colspan="3">{{ __('documents.statement.totals') }}</td><td class="n">{{ $money($statement['allocated_minor']) }}</td><td class="n">{{ $money($statement['settled_minor']) }}</td><td class="n">{{ $money($statement['closing_minor']) }}</td></tr>
        </tbody>
    </table>
    <p class="fx-documents-muted">{{ __('documents.statement.closing_note', ['date' => $statement['period']['to']]) }}</p>
</x-fx.document>
