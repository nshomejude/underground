@php
    // Optional display fonts (OFL TTFs dropped into resources/fonts/certificates/). Absent = DejaVu Serif.
    $fxcFonts = [];
    foreach (['FX Display' => ['Cinzel-Bold.ttf', 'bold'], 'FX Serif' => ['SourceSerif4-Semibold.ttf', 'normal'], 'FX Serif Bold' => ['SourceSerif4-Bold.ttf', 'bold']] as $family => [$file, $weight]) {
        $path = resource_path('fonts/certificates/'.$file);
        if (is_file($path)) {
            $fxcFonts[$family] = [str_replace('\\', '/', $path), $weight];
        }
    }
    $fxcDisplay = isset($fxcFonts['FX Display']) ? '"FX Display", ' : '';
@endphp
<style>
    @foreach ($fxcFonts as $family => [$path, $weight])
    @font-face { font-family: "{{ $family }}"; src: url("{{ ($inline ?? false) ? 'data:font/ttf;base64,'.base64_encode((string) file_get_contents($path)) : $path }}") format("truetype"); font-weight: {{ $weight }}; }
    @endforeach
    .fxc-title, .fxc-subtitle, .fxc-cat, .fxc-honor-fr, .fxc-holder, .fxi-plate-fr { font-family: {!! $fxcDisplay !!}"DejaVu Serif", Georgia, serif; }
    /* dompdf-safe: no CSS variables, flex or grid. Coordinates in mm on a 210 x 297 sheet. */
    .fxc-sheet { position: relative; width: 210mm; height: 296mm; overflow: hidden; background: #FBF7E8; color: #1d1a12; font-family: "DejaVu Serif", Georgia, "Times New Roman", serif; }
    .fxc-sheet * { box-sizing: border-box; }
    .fxc-sheet div, .fxc-sheet img, .fxc-sheet table { position: absolute; }
    .fxc-sheet td div, .fxc-sheet .fxc-sig div, .fxc-sheet .fxi-sig div, .fxc-sheet .fxc-cartouche div, .fxc-sheet .fxc-honor div, .fxc-sheet .fxi-plate div, .fxc-sheet .fxi-badge div { position: static; }
    .fxc-frame { left: 0; top: 0; width: 210mm; height: 296mm; }
    .fxc-sheet small { font-size: 78%; }
    .fxc-sheet i { font-style: italic; }

    .fxc-emblem { left: 49mm; top: 17mm; width: 35mm; height: 35mm; }
    .fxc-wordmark { left: 86mm; top: 18.5mm; width: 74mm; text-align: center; font-family: "DejaVu Sans", Arial, sans-serif; font-weight: bold; font-size: 38pt; line-height: 1; letter-spacing: -1px; }
    .fxc-fe { color: #0b5a35; }
    .fxc-capme { color: #c98d18; }
    .fxc-fedname { left: 86mm; top: 35mm; width: 74mm; text-align: center; font-family: "DejaVu Sans", Arial, sans-serif; font-weight: bold; font-size: 8pt; line-height: 1.12; color: #00321f; }
    .fxc-fedname-en { left: 84mm; top: 44.5mm; width: 78mm; text-align: center; font-family: "DejaVu Sans", Arial, sans-serif; font-weight: bold; font-size: 4.6pt; color: #00321f; border-top: 0.35mm solid #c98d18; padding-top: 0.6mm; }
    .fxc-holo { left: 166mm; top: 20mm; width: 26mm; height: 26.5mm; }

    .fxc-title { left: 15mm; top: 53mm; width: 180mm; text-align: center; font-weight: bold; font-size: 35pt; line-height: 1; color: #00321f; letter-spacing: -0.8px; }
    .fxc-star { left: 100mm; top: 66.5mm; width: 10mm; text-align: center; font-family: "DejaVu Sans", sans-serif; font-size: 11pt; color: #c98d18; }
    .fxc-subtitle { left: 15mm; top: 70mm; width: 180mm; text-align: center; font-weight: bold; font-size: 17pt; line-height: 1; color: #5a4413; letter-spacing: 1.2px; }

    .fxc-cat { left: 15mm; top: 82mm; width: 180mm; text-align: center; font-weight: bold; font-size: 19pt; line-height: 1; }
    .fxc-orn { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #c98d18; font-weight: normal; }
    .fxc-cat-en { left: 15mm; top: 90mm; width: 180mm; text-align: center; font-weight: bold; font-size: 11pt; color: #6b4f12; letter-spacing: 1px; }

    .fxc-cert { left: 18mm; width: 174mm; text-align: center; font-size: 9.6pt; line-height: 1.34; color: #1d1a12; }
    .fxc-cert i { color: #3b3426; }

    .fxc-honor { left: 30mm; top: 102.5mm; width: 150mm; height: 22mm; text-align: center; background: #003726; border: 0.8mm solid #c98d18; border-radius: 4mm; padding-top: 2.4mm; }
    .fxc-honor-fr { font-weight: bold; font-size: 22pt; line-height: 1; color: #eeb337; }
    .fxc-honor-en { font-weight: bold; font-size: 12pt; color: #eeb337; letter-spacing: 1px; margin-top: 1mm; }

    .fxc-cartouche { left: 18mm; width: 174mm; height: 25.3mm; text-align: center; padding-top: 4.2mm; }
    .fxc-cartouche-art { left: 18mm; width: 174mm; height: 25.3mm; }
    .fxc-holder { font-weight: bold; line-height: 1.05; color: #0f1a12; }
    .fxc-holder-sub { font-weight: bold; font-size: 9.5pt; letter-spacing: 1.6px; color: #6b4f12; margin-top: 1.4mm; }
    .fxc-v-honorary .fxc-cartouche { padding-top: 2mm; }

    .fxc-data { left: 25mm; width: 150mm; border-collapse: collapse; font-size: 8.8pt; line-height: 1.08; }
    .fxc-data th { width: 63mm; text-align: left; font-weight: normal; padding: 0.7mm 0; vertical-align: top; color: #1d1a12; }
    .fxc-data th i { color: #4a4434; font-size: 8pt; }
    .fxc-data td { padding: 0.7mm 0; vertical-align: top; color: #1d1a12; }
    .fxc-tight { font-size: 8.3pt; line-height: 1.02; }
    .fxc-tight th, .fxc-tight td { padding: 0.45mm 0; }
    .fxc-tight th i { font-size: 7.5pt; }
    .fxc-en { font-size: 8.2pt; color: #3b3426; font-weight: normal; }
    .fxc-tbd i { font-size: 7.6pt; }

    .fxc-place { left: 140mm; width: 52mm; text-align: right; font-size: 9.5pt; line-height: 1.25; }
    .fxc-place u { text-decoration: none; border-bottom: 0.25mm solid #1d1a12; }

    .fxc-sig { top: 229mm; width: 70mm; text-align: center; font-size: 10pt; line-height: 1.2; }
    .fxc-sig i { font-size: 8.8pt; color: #3b3426; }
    .fxc-sig-ink { height: 10mm; margin: 1mm auto 0; }
    .fxc-sig-ink img { position: static; height: 10mm; }
    .fxc-sig-line { border-top: 0.3mm solid #1d1a12; margin: 0 6mm; padding-top: 0.8mm; font-weight: bold; font-size: 8.8pt; }

    .fxc-seal { left: 80mm; top: 215mm; width: 50mm; height: 50mm; }
    .fxc-serial { left: 24mm; top: 265mm; width: 60mm; font-size: 8.6pt; }
    .fxc-serial span { color: #d00820; font-weight: bold; font-size: 13pt; }
    .fxc-barcode { left: 82mm; top: 261mm; width: 46mm; height: 11mm; }
    .fxc-barcode img, .fxc-barcode svg { position: static; width: 46mm; height: 11mm; display: block; }
    .fxc-barcode-text { left: 82mm; top: 272.5mm; width: 46mm; text-align: center; font-family: "DejaVu Sans", Arial, sans-serif; font-weight: bold; font-size: 7pt; }
    .fxc-qr { left: 142mm; top: 259.5mm; width: 16mm; height: 16mm; background: #fff; padding: 0.6mm; border: 0.25mm solid #1d1a12; }
    .fxc-qr img, .fxc-qr svg, .fxc-qr span { position: static; width: 14.6mm; height: 14.6mm; display: block; }
    .fxi-qr img, .fxi-qr svg, .fxi-qr span { position: static; width: 100%; height: 100%; display: block; }
    .fxc-verify { left: 160mm; top: 259.5mm; width: 34mm; font-size: 6.8pt; line-height: 1.18; }
    .fxc-caps { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 4.9pt; text-transform: uppercase; }
    .fxc-micro, .fxi-micro { left: 40mm; top: 277.2mm; width: 130mm; height: 2mm; overflow: hidden; white-space: nowrap; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 2.6pt; letter-spacing: 0.3px; color: #8a6d2f; text-align: center; }

    /* ---- Institutional / corporate partner ---- */
    .fxi-rep { left: 16mm; top: 8mm; width: 50mm; text-align: center; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 6.6pt; letter-spacing: 1.2px; line-height: 1.4; }
    .fxi-flag { left: 32mm; top: 16mm; width: 18mm; height: 8mm; border-collapse: collapse; }
    .fxi-flag td, .fxi-ribbon td { width: 33%; text-align: center; font-family: "DejaVu Sans", sans-serif; font-size: 8pt; padding: 0; }
    .fxi-motto { left: 16mm; top: 25.5mm; width: 50mm; text-align: center; font-size: 7.4pt; line-height: 1.35; }
    .fxi-no { left: 140mm; top: 8.5mm; width: 56mm; text-align: right; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 7.6pt; letter-spacing: 0.8px; }
    .fxi-slogan { left: 145mm; top: 26mm; width: 50mm; text-align: right; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 6pt; letter-spacing: 0.9px; line-height: 1.5; }
    .fxi-emblem { left: 92mm; top: 10mm; width: 26mm; height: 26mm; }
    .fxi-word { left: 70mm; top: 35.5mm; width: 70mm; text-align: center; font-family: "DejaVu Sans", Arial, sans-serif; font-weight: bold; font-size: 17pt; color: #c98d18; }
    .fxi-fed { left: 65mm; top: 43mm; width: 80mm; text-align: center; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 7.2pt; letter-spacing: 0.6px; line-height: 1.35; }
    .fxi-fed-en { left: 65mm; top: 51.5mm; width: 80mm; text-align: center; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 7pt; letter-spacing: 0.7px; line-height: 1.35; color: #8a6d2f; border-top: 0.3mm solid #c98d18; padding-top: 0.8mm; }
    .fxi-plate { left: 37mm; top: 62mm; width: 136mm; height: 27mm; text-align: center; background: #00402b; border: 1.2mm solid #c98d18; padding-top: 2.6mm; }
    .fxi-plate-fr { font-weight: bold; font-size: 27pt; line-height: 1; color: #f2d48a; }
    .fxi-plate-en { font-weight: bold; font-size: 14pt; letter-spacing: 2px; color: #f2d48a; margin-top: 1.4mm; }
    .fxi-badge { left: 41mm; top: 94mm; width: 128mm; height: 17mm; text-align: center; border: 0.9mm solid #c98d18; border-radius: 3mm; padding-top: 2mm; }
    .fxi-badge-fr { font-weight: bold; font-size: 13.5pt; color: #f2d48a; line-height: 1.1; }
    .fxi-badge-en { font-size: 10pt; color: #e8f0f6; letter-spacing: 0.6px; margin-top: 0.6mm; }
    .fxi-text { left: 30mm; top: 117mm; width: 150mm; text-align: center; font-size: 10.4pt; line-height: 1.35; }
    .fxi-holder { left: 30mm; top: 128mm; width: 150mm; width: 160mm; text-align: center; font-weight: bold; line-height: 1.1; color: #111; border-bottom: 0.35mm solid #c98d18; padding-bottom: 2mm; }
    .fxi-text2 { left: 30mm; top: 143.5mm; width: 150mm; text-align: center; font-size: 10.2pt; line-height: 1.35; }
    .fxi-data { left: 34mm; top: 172mm; width: 146mm; border-collapse: collapse; font-size: 8.4pt; line-height: 1.04; }
    .fxi-data th { width: 58mm; text-align: left; font-weight: normal; padding: 0.4mm 0; vertical-align: top; }
    .fxi-data th i { color: #4a4434; }
    .fxi-data td { padding: 0.4mm 0; vertical-align: top; }
    .fxi-colon { width: 4mm; }
    .fxi-seal { left: 84mm; top: 238mm; width: 38mm; height: 38mm; }
    .fxi-ribbon { left: 92mm; top: 272mm; width: 24mm; height: 13mm; border-collapse: collapse; }
    .fxi-sig { left: 122mm; top: 248mm; width: 42mm; text-align: center; font-size: 9.2pt; line-height: 1.2; }
    .fxi-holo { left: 167mm; top: 243mm; width: 24mm; height: 23mm; }
    .fxi-barcode { left: 166mm; top: 268.5mm; width: 28mm; height: 8.5mm; }
    .fxi-barcode img, .fxi-barcode svg { position: static; width: 28mm; height: 8.5mm; display: block; }
    .fxi-barcode-text { left: 163mm; top: 277.5mm; width: 34mm; text-align: center; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 6pt; }
    .fxi-qr { left: 12mm; top: 252mm; width: 20mm; height: 20mm; background: #fff; padding: 0.6mm; }
    .fxi-verify { left: 12mm; top: 273mm; width: 50mm; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 5.6pt; line-height: 1.35; }
    .fxi-micro { top: 288.5mm; }
</style>
