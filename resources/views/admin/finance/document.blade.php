<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $document->number }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; color: #111; margin: 40px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        td, th { border-bottom: 1px solid #ccc; padding: 8px; text-align: left; }
        .amount { text-align: right; font-weight: bold; }
        .muted { color: #666; font-size: 12px; }
    </style>
</head>
<body>
    <h1>FECAPME — {{ $document->kind === 'invoice' ? 'Facture' : 'Reçu' }} {{ $document->number }}</h1>
    <p class="muted">Émis le {{ \Illuminate\Support\Carbon::parse($document->issued_at)->format('d/m/Y') }}@if ($document->member_id) · Membre n° {{ $document->member_id }}@endif</p>
    <table>
        <tr><th>Désignation</th><th class="amount">Montant</th></tr>
        <tr><td>{{ $document->description }}</td><td class="amount">{{ number_format((int) $document->amount_minor, 0, ',', ' ') }} {{ $document->currency === 'XAF' ? 'FCFA' : $document->currency }}</td></tr>
    </table>
    <p class="muted">Référence : {{ $document->source_type }} / {{ $document->source_id }}</p>
</body>
</html>
