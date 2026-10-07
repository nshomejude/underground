@php $money = fn ($v) => \Shared\Money\Money::format((int) $v); @endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Relevé {{ $statement['beneficiary']['name'] }} {{ $statement['period']['from'] }} – {{ $statement['period']['to'] }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; color: #111; background: #fff; margin: 32px; font-size: 13px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        td, th { border-bottom: 1px solid #ccc; padding: 6px 8px; text-align: left; }
        .n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .muted { color: #666; font-size: 12px; }
        .tot td { font-weight: bold; border-top: 2px solid #111; }
        .bar { margin-bottom: 16px; }
        @media print { .bar { display: none; } body { margin: 12mm; } }
    </style>
</head>
<body>
    <div class="bar"><a href="{{ $back }}">← Retour</a> · <a href="#" onclick="window.print();return false;">Imprimer / PDF</a></div>
    <h1>Relevé de quote-part — {{ $statement['beneficiary']['name'] }}</h1>
    <p class="muted">{{ config('app.legal_name') }} · période du {{ $statement['period']['from'] }} au {{ $statement['period']['to'] }} · montants en FCFA · édité le {{ now()->format('d/m/Y H:i') }}</p>

    <table>
        <thead>
            <tr><th>Date</th><th>Libellé</th><th class="n">Encaissé</th><th class="n">Dû (+)</th><th class="n">Réglé / annulé (−)</th><th class="n">Solde</th></tr>
        </thead>
        <tbody>
            <tr><td>{{ $statement['period']['from'] }}</td><td>Solde à nouveau</td><td></td><td></td><td></td><td class="n">{{ $money($statement['opening_minor']) }}</td></tr>
            @foreach ($statement['lines'] as $line)
                <tr>
                    <td>{{ $line['date'] }}</td><td>{{ $line['description'] }}</td>
                    <td class="n">{{ $line['gross_minor'] ? $money($line['gross_minor']) : '' }}</td>
                    <td class="n">{{ $line['credit_minor'] ? $money($line['credit_minor']) : '' }}</td>
                    <td class="n">{{ $line['debit_minor'] ? $money($line['debit_minor']) : '' }}</td>
                    <td class="n">{{ $money($line['balance_minor']) }}</td>
                </tr>
            @endforeach
            <tr class="tot"><td colspan="3">Totaux de la période</td><td class="n">{{ $money($statement['allocated_minor']) }}</td><td class="n">{{ $money($statement['settled_minor']) }}</td><td class="n">{{ $money($statement['closing_minor']) }}</td></tr>
        </tbody>
    </table>
    <p class="muted">Solde de clôture = montant restant dû au {{ $statement['period']['to'] }}.</p>
</body>
</html>
