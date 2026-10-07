<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>FECAPME membership card</title>
<style>
    @page { size: 85.6mm 53.98mm; margin: 0; }
    body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #0f172a; font-size: 7pt; }
    .card { width: 85.6mm; height: 53.98mm; position: relative; overflow: hidden; }
    .band { background: #0b3d2e; color: #fff; padding: 2.4mm 3.2mm; height: 8mm; }
    .band b { font-size: 9pt; letter-spacing: .5pt; }
    .band span { float: right; font-size: 6pt; margin-top: 1mm; }
    .body { padding: 2.6mm 3.2mm; }
    .name { font-size: 9.5pt; font-weight: bold; margin: 0 0 .8mm; }
    .k { color: #64748b; font-size: 5.5pt; text-transform: uppercase; letter-spacing: .4pt; }
    .v { font-size: 7.5pt; margin-bottom: 1.2mm; }
    .qr { position: absolute; right: 3.2mm; bottom: 3mm; width: 19mm; height: 19mm; }
    .foot { position: absolute; left: 3.2mm; bottom: 2mm; font-size: 5pt; color: #64748b; }
</style>
</head>
<body>
<div class="card">
    <div class="band"><b>{{ config('app.legal_name') }}</b><span>MEMBERSHIP CARD</span></div>
    <div class="body">
        <p class="name">{{ $name }}</p>
        @if ($company !== '')<div class="k">Company</div><div class="v">{{ $company }}</div>@endif
        <div class="k">Member no.</div><div class="v">{{ $memberNumber }}</div>
        <div class="k">Tier &middot; valid through</div><div class="v">{{ $tier }} &middot; {{ $validThrough }}</div>
    </div>
    <img class="qr" src="{{ $qrSvg }}" alt="Verify">
    <div class="foot">Verify: {{ $verifyUrl }}</div>
</div>
</body>
</html>
