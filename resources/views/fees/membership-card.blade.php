{{--
    Printable CR80 membership card (85.6 x 53.98 mm), two pages: front, back.
    Rendered by dompdf via CertificateIssuer (MembershipCardIssuer). dompdf has no
    flex/grid, gradients or object-fit, so every layer is absolutely positioned in
    mm and the art is pre-rendered PNG (docs/design/card_art.py -> resources/cards/art).
    Bilingual by design (FR first, EN second), matching the Premium card mockup.

    Data: name, company, memberNumber, tier, validThrough, joinedOn, validity,
    publicVerifyUrl, contact{website,email,phone,address}, verifyUrl, qrSvg.
--}}
@php
    $art = fn (string $file) => 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path('cards/art/'.$file)));
    $emblem = 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('images/brand/fecapme-emblem-512.png')));
    $barText = preg_replace('/[^ -~]/', '', \Illuminate\Support\Str::ascii($memberNumber)) ?: 'FECAPME';
    $bits = \App\Support\Code128::modules($barText);
    $module = 12 / strlen($bits); // mm per module across a 12 mm symbol (clear of the map)
    $bars = [];
    preg_match_all('/1+/', $bits, $runs, PREG_OFFSET_CAPTURE);
    foreach ($runs[0] as [$run, $at]) {
        $bars[] = [round($at * $module, 3), round(strlen($run) * $module, 3)];
    }
    $icons = ['web' => $art('icon-web.png'), 'mail' => $art('icon-mail.png'), 'phone' => $art('icon-phone.png'), 'pin' => $art('icon-pin.png')];
    $companyLine = $company !== '' ? $company : $name;
    // Text column 30.4..71.4 mm; the QR + hologram column (x >= 72.6 mm) is reserved.
    $fit = \Infrastructure\Fees\MembershipCardIssuer::fitCompany($companyLine, 41.0, 0.64);
    $contact ??= ['website' => '', 'email' => '', 'phone' => '', 'address' => ''];
    $joinedOn ??= '';
    $validity ??= $validThrough;
    $publicVerifyUrl ??= rtrim((string) config('app.url'), '/').'/verify';
@endphp
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>FECAPME — carte de membre / membership card</title>
<style>
    @page { size: 85.6mm 53.98mm; margin: 0; }
    * { margin: 0; padding: 0; }
    html, body { margin: 0; padding: 0; }
    body { font-family: Helvetica, sans-serif; color: #10251d; font-size: 5pt; }
    .face { position: relative; width: 85.6mm; height: 53.98mm; overflow: hidden; background: #efe7d8; page-break-after: always; }
    .face.last { page-break-after: auto; }
    .abs { position: absolute; }
    .serif { font-family: Times, serif; }
    .cond { font-family: Times, serif; }
    .gold { color: #e0ad45; }
    .up { text-transform: uppercase; }

    /* front */
    .fx-wordmark { left: 2.6mm; top: 15.4mm; width: 21mm; text-align: center; font-weight: bold; font-size: 10.5pt; letter-spacing: .3pt; color: #e3b04b; }
    .fx-fed { left: 2.6mm; width: 21mm; color: #ffffff; font-size: 3.7pt; line-height: 1.22; letter-spacing: .15pt; }
    .fx-fed.en { color: #e9e2cc; font-size: 3.5pt; letter-spacing: .35pt; }
    .fx-rule { height: .18mm; background: #c99a3c; }
    .fx-title { left: 30.4mm; top: 6.2mm; font-size: 10.8pt; font-weight: bold; color: #0e2a20; letter-spacing: .2pt; }
    .fx-sub { left: 30.6mm; top: 11.9mm; font-size: 5.4pt; letter-spacing: 1.9pt; color: #a8761f; }
    .fx-rep { right: 3.4mm; top: 1.6mm; text-align: right; font-size: 3.6pt; line-height: 1.35; letter-spacing: .3pt; color: #1b2a24; }
    .lbl { font-size: 4.7pt; color: #1b2a24; }
    .lbl b { font-family: Times, serif; }
    .lbl i { font-family: Times, serif; color: #384a42; }
    .val { font-family: Times, serif; font-size: 7pt; color: #10251d; }
    .company { font-family: Times, serif; font-weight: bold; color: #0b1f18; text-transform: uppercase; white-space: nowrap; }

    /* back */
    .bx-word { left: 4mm; top: 2.2mm; font-size: 8.6pt; font-weight: bold; letter-spacing: .4pt; color: #e3b04b; }
    .bx-motto { right: 3.4mm; top: 1.9mm; text-align: right; font-size: 3.7pt; letter-spacing: .4pt; line-height: 1.45; color: #e3b04b; }
    .bx-h { font-size: 4.3pt; font-weight: bold; letter-spacing: .3pt; color: #10251d; }
    .bx-list { font-size: 4.05pt; line-height: 1.12; color: #1f2d27; }
    .bx-list td { vertical-align: top; padding: 0 0 .2mm 0; }
    .bx-list td.n { width: 2.4mm; }
    .bx-small { font-size: 4.4pt; line-height: 1.3; color: #1f2d27; }
    .bx-url { font-size: 5.2pt; font-weight: bold; color: #0b1f18; }
    .bx-foot { left: 2.4mm; top: 45.6mm; width: 69mm; font-size: 4.5pt; color: #1b2a24; }
    .bx-foot td { white-space: nowrap; vertical-align: middle; padding: 0 1.2mm 0 0; }
    .bx-foot img { width: 2.6mm; height: 2.6mm; vertical-align: middle; margin-right: .8mm; }
</style>
</head>
<body>

{{-- ================================ FRONT ================================ --}}
<div class="face">
    <img class="abs" src="{{ $art('front-panel.png') }}" style="left:0;top:0;width:28.05mm;height:53.98mm" alt="">
    {{-- line art sits under text, so it is faded to 12% --}}
    <img class="abs" src="{{ $art('monument.png') }}" style="left:61.6mm;top:3.6mm;width:12.4mm;height:29.9mm;opacity:.12" alt="">

    <img class="abs" src="{{ $emblem }}" style="left:6.9mm;top:3.2mm;width:11.6mm;height:11.6mm" alt="FECAPME">
    <div class="abs fx-wordmark">FECAPME</div>
    <div class="abs fx-fed up" style="top:20.2mm">Fédération camerounaise<br>des petites et moyennes<br>entreprises</div>
    <div class="abs fx-rule" style="left:2.6mm;top:25.7mm;width:18.6mm"></div>
    <div class="abs fx-fed en up" style="top:26.5mm">Cameroonian federation<br>of small and medium<br>sized enterprises</div>
    <img class="abs" src="{{ $art('chip.png') }}" style="left:6.3mm;top:36.2mm;width:8.3mm;height:7.35mm" alt="">

    <div class="abs fx-rep up">République du Cameroun<br>Republic of Cameroon</div>
    <img class="abs" src="{{ $art('flag-cm.png') }}" style="left:74mm;top:5.6mm;width:8.2mm;height:5.47mm" alt="">

    <div class="abs fx-title serif">CARTE DE MEMBRE</div>
    <div class="abs fx-sub">MEMBERSHIP CARD</div>
    <div class="abs fx-rule" style="left:30.6mm;top:15.6mm;width:17mm"></div>

    <div class="abs lbl" style="left:30.4mm;top:19.2mm"><b>Entreprise</b> / <i>Company</i></div>
    <div class="abs company" style="left:30.4mm;top:21.5mm;width:41mm;overflow:hidden;font-size:{{ $fit['size'] }}pt;line-height:1.05">{!! collect($fit['lines'])->map(fn ($l) => e($l))->implode('<br>') !!}</div>

    <div class="abs lbl" style="left:30.4mm;top:27.4mm"><b>N° de membre</b> / <i>Member No.</i></div>
    <div class="abs val" style="left:30.4mm;top:29.6mm">{{ $memberNumber }}</div>

    <div class="abs lbl" style="left:30.4mm;top:34.4mm"><b>Catégorie</b> / <i>Category</i></div>
    <div class="abs val" style="left:30.4mm;top:36.6mm">{{ $tier }}</div>

    <div class="abs lbl" style="left:30.4mm;top:40.6mm"><b>Date d'adhésion</b> / <i>Membership Date</i></div>
    <div class="abs val" style="left:30.4mm;top:42.6mm;font-size:6.6pt">{{ $joinedOn }}</div>
    <div class="abs lbl" style="left:30.4mm;top:46.2mm"><b>Validité</b> / <i>Validity</i></div>
    <div class="abs val" style="left:30.4mm;top:48.2mm;font-size:6.6pt">{{ $validity }}</div>

    <div class="abs" style="left:73.3mm;top:23.6mm;width:10.4mm;height:10.4mm;background:#ffffff;padding:.5mm">
        <img src="{{ $qrSvg }}" style="width:10.4mm;height:10.4mm" alt="QR">
    </div>
    <img class="abs" src="{{ $art('hologram.png') }}" style="left:73.6mm;top:40.4mm;width:10.4mm;height:10.2mm" alt="">
</div>

{{-- ================================ BACK ================================ --}}
<div class="face last">
    <img class="abs" src="{{ $art('cameroon-map.png') }}" style="left:72.4mm;top:31.6mm;width:13mm;height:19.15mm" alt="">
    <img class="abs" src="{{ $art('back-band.png') }}" style="left:0;top:0;width:85.6mm;height:7.7mm" alt="">
    <div class="abs bx-word">FECAPME</div>
    <div class="abs bx-motto up">Une PME forte pour un Cameroun plus prospère<br>A strong SME sector for a more prosperous Cameroon</div>

    <img class="abs" src="{{ $art('douala.png') }}" style="left:.2mm;top:10.2mm;width:30mm;height:17.74mm" alt="">
    <div class="abs serif" style="left:4.2mm;top:29.6mm;font-size:5.6pt;font-weight:bold;letter-spacing:.4pt;color:#1b2a24">DOUALA</div>
    <div class="abs up" style="left:4.2mm;top:32.2mm;font-size:3.5pt;line-height:1.3;letter-spacing:.3pt;color:#1b2a24">Capitale économique<br>Economic capital</div>

    <div class="abs" style="left:30.2mm;top:11.6mm;width:27.9mm">
        <div class="bx-h">CONDITIONS D'UTILISATION</div>
        <table class="bx-list cond" cellspacing="0" style="margin-top:.5mm;width:27.9mm">
            <tr><td class="n">1.</td><td>Cette carte est personnelle et non transférable.</td></tr>
            <tr><td class="n">2.</td><td>Elle atteste de l'adhésion de l'entreprise à la FECAPME.</td></tr>
            <tr><td class="n">3.</td><td>Toute utilisation frauduleuse est strictement interdite.</td></tr>
            <tr><td class="n">4.</td><td>En cas de perte, veuillez contacter la FECAPME.</td></tr>
        </table>
        <div class="bx-h" style="margin-top:1.1mm">TERMS OF USE</div>
        <table class="bx-list cond" cellspacing="0" style="margin-top:.5mm;width:27.9mm;font-style:italic">
            <tr><td class="n">1.</td><td>This card is personal and non-transferable.</td></tr>
            <tr><td class="n">2.</td><td>It certifies the company's membership in FECAPME.</td></tr>
            <tr><td class="n">3.</td><td>Any fraudulent use is strictly prohibited.</td></tr>
            <tr><td class="n">4.</td><td>If lost, please contact FECAPME.</td></tr>
        </table>
    </div>

    <div class="abs" style="left:58.4mm;top:12.2mm;width:.18mm;height:27.6mm;background:#a8761f"></div>

    <div class="abs" style="left:60mm;top:11.6mm;width:24.4mm">
        <div class="bx-h" style="font-size:3.9pt;white-space:nowrap">VÉRIFICATION / VERIFICATION</div>
        <div class="bx-small cond" style="margin-top:.6mm">Scannez le QR code ou visitez :</div>
        <div class="bx-url cond">{{ $publicVerifyUrl }}</div>
        <div class="bx-small cond" style="margin-top:.3mm;font-style:italic">Scan the QR code or visit:</div>
        <div class="bx-small cond">{{ $publicVerifyUrl }}</div>
    </div>
    @foreach ($bars as [$x, $w])
        <div class="abs" style="left:{{ 60 + $x }}mm;top:29.4mm;width:{{ $w }}mm;height:6.2mm;background:#111111"></div>
    @endforeach
    <div class="abs cond" style="left:60mm;top:36.3mm;font-size:4.7pt;font-weight:bold;color:#0b1f18">{{ $memberNumber }}</div>

    @php
        $items = array_values(array_filter([
            ['web', $contact['website']], ['mail', $contact['email']], ['phone', $contact['phone']], ['pin', $contact['address']],
        ], fn ($i) => $i[1] !== ''));
        $weight = max(1, array_sum(array_map(fn ($i) => mb_strlen($i[1]) + 6, $items)));
    @endphp
    <table class="abs bx-foot cond" cellspacing="0">
        <tr>
            @foreach ($items as [$ico, $text])
                <td style="width:{{ round(100 * (mb_strlen($text) + 6) / $weight, 2) }}%"><img src="{{ $icons[$ico] }}" alt="">{{ $text }}</td>
            @endforeach
        </tr>
    </table>
</div>

</body>
</html>
