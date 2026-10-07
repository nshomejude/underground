@php($art = \App\Services\Certificates\MembershipCertificateSheet::art())
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Participation certificate {{ $serial }}</title>
<style>
    @page { size: A4 portrait; margin: 0; }
    html, body { margin: 0; padding: 0; }
    .p { position: relative; width: 210mm; height: 297mm; overflow: hidden; font-family: "DejaVu Serif", Georgia, serif; color: #1d1a12; background: #FBF7E8; }
    .p div, .p img { position: absolute; }
    .frame { left: 0; top: 0; width: 210mm; height: 297mm; opacity: .55; }
    .emblem { left: 92mm; top: 24mm; width: 26mm; height: 26mm; }
    .org { left: 20mm; top: 52mm; width: 170mm; text-align: center; font-family: "DejaVu Sans", sans-serif; font-weight: bold; font-size: 8pt; letter-spacing: 1.4px; color: #00321f; }
    .t1 { left: 15mm; top: 64mm; width: 180mm; text-align: center; font-weight: bold; font-size: 30pt; color: #00321f; }
    .t2 { left: 15mm; top: 79mm; width: 180mm; text-align: center; font-weight: bold; font-size: 15pt; letter-spacing: 1.5px; color: #5a4413; }
    .body { left: 25mm; top: 96mm; width: 160mm; text-align: center; font-size: 11pt; line-height: 1.45; }
    .name { font-size: 22pt; font-weight: bold; margin: 3mm 0 1mm; border-bottom: 0.4mm solid #c98d18; padding-bottom: 2mm; }
    .petition { font-size: 14pt; font-weight: bold; color: #00321f; margin: 2mm 0; }
    .seal { left: 30mm; top: 214mm; width: 40mm; height: 40mm; }
    .qr { left: 140mm; top: 214mm; width: 36mm; height: 36mm; background: #fff; padding: 1mm; }
    .meta { left: 25mm; top: 258mm; width: 160mm; text-align: center; font-size: 8.5pt; }
    .hash { font-family: "DejaVu Sans Mono", monospace; font-size: 6.5pt; color: #5a5040; word-break: break-all; }
</style>
</head>
<body>
<div class="p">
    @if ($art['classic'])<img class="frame" src="{{ $art['classic'] }}" alt="">@endif
    @if ($art['emblem'])<img class="emblem" src="{{ $art['emblem'] }}" alt="FECAPME">@endif
    <div class="org">{{ mb_strtoupper((string) config('app.legal_name')) }}</div>
    <div class="t1">CERTIFICAT DE PARTICIPATION</div>
    <div class="t2">CERTIFICATE OF PARTICIPATION</div>
    <div class="body">
        Certifie que / <i>This certifies that</i>
        <div class="name">{{ $signature->signer_name }}</div>
        @if ($signature->signer_role)
            <div>{{ $signature->signer_role }}</div>
        @endif
        a signé la pétition / <i>signed the petition</i>
        <div class="petition">{{ $petition->title }}</div>
        adressée à / <i>addressed to</i> {{ $petition->target_authority }}, le / <i>on</i> {{ $signature->signed_at->format('j F Y') }}.<br>
        The petition gathered {{ number_format($petition->signatures_count) }} signatures against a goal of {{ number_format($petition->signature_goal) }}.
    </div>
    @if ($art['seal'])<img class="seal" src="{{ $art['seal'] }}" alt="Sceau FECAPME">@endif
    <img class="qr" src="{{ $qrSvg }}" alt="QR code">
    <div class="meta">
        Serial {{ $serial }} · issued {{ $certificate->issued_at->format('j F Y') }}<br>
        <span class="hash">SHA-256 {{ $contentHash }}</span><br>
        <span class="hash">{{ $verifyUrl }}</span>
    </div>
</div>
</body>
</html>
