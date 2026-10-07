<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Participation certificate {{ $serial }}</title>
<style>
    @page { margin: 30mm 22mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11pt; color: #1b1b1b; text-align: center; }
    .eyebrow { font-size: 8pt; letter-spacing: 2px; text-transform: uppercase; color: #8a6d2f; }
    h1 { font-size: 22pt; margin: 6mm 0; color: #0b3d2e; }
    .name { font-size: 18pt; margin: 8mm 0 2mm; }
    .qr { width: 36mm; height: 36mm; margin: 8mm auto 2mm; }
    .hash { font-family: DejaVu Sans Mono, monospace; font-size: 8pt; word-break: break-all; color: #555; }
</style>
</head>
<body>
    <div class="eyebrow">{{ config('app.legal_name') }} · Certificate of participation</div>
    <h1>{{ $petition->title }}</h1>
    <p>This certifies that</p>
    <div class="name">{{ $signature->signer_name }}</div>
    @if ($signature->signer_role)
        <p>{{ $signature->signer_role }}</p>
    @endif
    <p>signed this petition addressed to {{ $petition->target_authority }} on {{ $signature->signed_at->format('j F Y') }}.<br>
        The petition gathered {{ number_format($petition->signatures_count) }} signatures against a goal of {{ number_format($petition->signature_goal) }}.</p>

    <img class="qr" src="{{ $qrSvg }}" alt="QR code">
    <p>Serial {{ $serial }} · issued {{ $certificate->issued_at->format('j F Y') }}</p>
    <p class="hash">SHA-256 {{ $contentHash }}</p>
    <p class="hash">{{ $verifyUrl }}</p>
</body>
</html>
