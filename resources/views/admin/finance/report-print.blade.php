@php
    $money = fn ($v, string $key = '') => is_int($v) ? (str_ends_with($key, '_minor') ? \Shared\Money\Money::format($v) : number_format($v, 0, ',', ' ')) : $v;
    $params = array_filter($report['params'] ?? [], fn ($v) => is_scalar($v) && $v !== '');
    $backUrl = route('admin.finance.reports.show', [$report['report']] + array_filter(array_diff_key($input, ['format' => 1])));
@endphp
<x-fx.document :title="$report['title']" :back="$backUrl" :landscape="count($report['columns']) > 5">
    <p class="fx-documents-eyebrow">{{ __('documents.statement.report') }}</p>
    <h1 class="fx-documents-title">{{ $report['title'] }}</h1>
    <p class="fx-documents-muted">{{ __('documents.issued_on', ['date' => now()->format('d/m/Y H:i')]) }}</p>

    @if (count($params) > 0)
        <dl class="fx-documents-meta">
            @foreach ($params as $key => $value)
                <div><dt>{{ $key }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    @endif

    <table class="fx-documents-table">
        <thead><tr>@foreach ($report['columns'] as $key => $label)<th class="{{ str_ends_with($key, '_minor') ? 'n' : '' }}">{{ $label }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($report['rows'] as $row)
                <tr>
                    @foreach (array_keys($report['columns']) as $key)
                        @php $value = is_array($row[$key] ?? null) ? json_encode($row[$key]) : ($row[$key] ?? ''); @endphp
                        <td class="{{ str_ends_with($key, '_minor') ? 'n' : '' }}">{{ $money($value, $key) }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (! empty($report['totals']))
        <dl class="fx-documents-meta">
            @foreach ($report['totals'] as $key => $value)
                <div><dt>{{ str_replace('_minor', '', $key) }}</dt><dd>{{ $money($value, $key) }}</dd></div>
            @endforeach
        </dl>
    @endif
</x-fx.document>
