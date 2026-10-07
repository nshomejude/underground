@php
    $money = fn ($v) => \Shared\Money\Money::format((int) $v);
    $mine = $summary['beneficiaries'][0] ?? null;
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quote-part opérateur</title>
    <style>
        body { font-family: system-ui, Arial, sans-serif; color: #111; background: #fff; margin: 0 auto; padding: 24px 16px; max-width: 1000px; font-size: 14px; }
        h1 { font-size: 22px; margin: 0 0 4px; } h2 { font-size: 14px; text-transform: uppercase; letter-spacing: .05em; color: #555; margin-top: 28px; }
        .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-top: 16px; }
        .card { border: 1px solid #ddd; border-radius: 8px; padding: 12px; } .card b { display: block; font-size: 20px; margin-top: 4px; }
        table { width: 100%; border-collapse: collapse; } td, th { border-bottom: 1px solid #eee; padding: 6px 8px; text-align: left; }
        .n { text-align: right; font-variant-numeric: tabular-nums; } .muted { color: #666; font-size: 12px; }
        .wrap { overflow-x: auto; }
    </style>
</head>
<body>
    <h1>Quote-part {{ $mine['name'] ?? '' }}</h1>
    <form method="GET" class="muted">
        Du <input type="date" name="from" value="{{ $from }}"> au <input type="date" name="to" value="{{ $to }}"> <button type="submit">Afficher</button>
        · <a href="{{ route('operator.revenue-share.statement', ['from' => $from, 'to' => $to]) }}">Relevé imprimable</a>
    </form>

    <div class="cards">
        <div class="card">Encaissé par FECAPME (net)<b>{{ $money($summary['net_collected_minor']) }}</b></div>
        <div class="card">Quote-part due (période)<b>{{ $money($mine['share_minor'] ?? 0) }}</b></div>
        <div class="card">Reversé (période)<b>{{ $money($mine['settled_minor'] ?? 0) }}</b></div>
        <div class="card">Reste dû au {{ $to }}<b>{{ $money($mine['outstanding_minor'] ?? 0) }}</b></div>
    </div>

    @php $key = ($mine['beneficiary'] ?? '').'_minor'; @endphp
    @foreach (['by_purpose' => 'Par type de frais', 'by_channel' => 'Par canal'] as $section => $title)
        <h2>{{ $title }}</h2>
        <div class="wrap"><table>
            <tr><th>{{ $section === 'by_purpose' ? 'Motif' : 'Canal' }}</th><th class="n">Encaissé</th><th class="n">Quote-part</th></tr>
            @forelse ($summary[$section] as $row)
                <tr><td>{{ $row['label'] }}</td><td class="n">{{ $money($row['gross_minor']) }}</td><td class="n">{{ $money($row[$key] ?? 0) }}</td></tr>
            @empty
                <tr><td colspan="3" class="muted">Aucune donnée.</td></tr>
            @endforelse
        </table></div>
    @endforeach

    <h2>Reversements reçus</h2>
    <div class="wrap"><table>
        <tr><th>Date</th><th>Moyen</th><th>Référence</th><th class="n">Montant</th><th></th></tr>
        @forelse ($settlements['data'] as $s)
            <tr><td>{{ $s['settled_on'] }}</td><td>{{ strtoupper($s['method']) }}</td><td>{{ $s['reference'] }}</td><td class="n">{{ $money($s['amount_minor']) }}</td>
                <td>@if ($s['has_proof'])<a href="{{ route('operator.revenue-share.settlements.proof', $s['id']) }}">Justificatif</a>@endif</td></tr>
        @empty
            <tr><td colspan="5" class="muted">Aucun reversement.</td></tr>
        @endforelse
    </table></div>
</body>
</html>
