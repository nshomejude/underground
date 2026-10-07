<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Petition record {{ $serial }}</title>
<style>
    @page { margin: 26mm 20mm 22mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5pt; color: #1b1b1b; }
    .rule { position: fixed; left: -12mm; right: -12mm; top: -18mm; bottom: -14mm; border: 1.6mm solid #003726; }
    .rule-in { position: fixed; left: -9mm; right: -9mm; top: -15mm; bottom: -11mm; border: 0.5mm solid #c98d18; }
    .emblem { width: 18mm; height: 18mm; float: left; margin-right: 4mm; }
    h1 { font-family: DejaVu Serif, serif; font-size: 20pt; margin: 0 0 4mm; color: #003726; }
    .eyebrow { font-size: 8pt; letter-spacing: 2px; text-transform: uppercase; color: #8a6d2f; }
    table.meta { width: 100%; border-collapse: collapse; margin: 6mm 0; }
    table.meta td { padding: 2mm 3mm; border-bottom: 1px solid #ddd; vertical-align: top; }
    table.meta td.k { width: 38%; color: #555; }
    .hash { font-family: DejaVu Sans Mono, monospace; font-size: 8pt; word-break: break-all; }
    .qr { float: right; width: 34mm; height: 34mm; margin-left: 6mm; }
    .demands { white-space: pre-line; margin: 3mm 0 6mm; }
    table.annex { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
    table.annex th, table.annex td { border-bottom: 1px solid #e3e3e3; padding: 1.5mm 2mm; text-align: left; }
    .foot { margin-top: 8mm; font-size: 8pt; color: #666; }
</style>
</head>
<body>
    <div class="rule"></div><div class="rule-in"></div>
    <img class="qr" src="{{ $qrSvg }}" alt="QR code">
    @php($emblem = \App\Services\Certificates\MembershipCertificateSheet::art()['emblem'])
    @if ($emblem)<img class="emblem" src="{{ $emblem }}" alt="FECAPME">@endif
    <div class="eyebrow">{{ config('app.legal_name') }} · Petition record certificate</div>
    <h1>{{ $petition->title }}</h1>
    <p>{{ $petition->summary }}</p>

    <table class="meta">
        <tr><td class="k">Serial</td><td>{{ $serial }}</td></tr>
        <tr><td class="k">Addressed to</td><td>{{ $petition->target_authority }}</td></tr>
        <tr><td class="k">Signatures</td><td>{{ number_format($signatures) }} (goal {{ number_format($petition->signature_goal) }})</td></tr>
        <tr><td class="k">Opened</td><td>{{ $petition->opened_at?->format('j F Y') ?? '—' }}</td></tr>
        <tr><td class="k">Closed</td><td>{{ $petition->closed_at?->format('j F Y') ?? '—' }}</td></tr>
        <tr><td class="k">Issued</td><td>{{ $certificate->issued_at->format('j F Y H:i') }} UTC</td></tr>
        <tr><td class="k">Content hash (SHA-256)</td><td class="hash">{{ $contentHash }}</td></tr>
        <tr><td class="k">Verify at</td><td class="hash">{{ $verifyUrl }}</td></tr>
    </table>

    <div class="eyebrow">Demands</div>
    <div class="demands">{{ $petition->demands }}</div>

    <div class="eyebrow">Annex: signatories ({{ count($signatories) }})</div>
    <table class="annex">
        <thead><tr><th>#</th><th>Signatory</th><th>Role</th><th>Signed (UTC)</th></tr></thead>
        <tbody>
            @foreach ($signatories as $i => $s)
                <tr><td>{{ $i + 1 }}</td><td>{{ $s['name'] }}</td><td>{{ $s['role'] ?? '' }}</td><td>{{ str_replace(['T', 'Z'], [' ', ''], $s['signed_at']) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <p class="foot">The content hash commits to the title, demands, addressee, dates, goal and the signatory list above.
        Scan the QR code or open the verify address to confirm this certificate is genuine and not revoked.</p>
</body>
</html>
