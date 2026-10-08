{{--
    A4 portrait membership certificate. Shared by the dompdf PDF (inline = false: images as data URIs)
    and the member-portal HTML preview (inline = true: QR and barcode as inline SVG).
    Every layer is absolutely positioned in millimetres because dompdf has no flex/grid.
    Expects the MembershipCertificateSheet data plus $verifyUrl and, for PDF, $qrSvg.
--}}
@php
    $v = $variant;
    $inst = ($v['layout'] ?? 'classic') === 'institutional';
    $plate = (bool) ($v['plate'] ?? false);
    $honor = $variantKey === 'honorary';
    // Vertical rhythm (mm) per family: plain (standard), category title (micro/startup/cooperative), honorary plate.
    $y = $honor ? ['cert' => 78.5, 'cart' => 127, 'table' => 149, 'place' => 209, 'sig' => 228]
        : ($plate ? ['cert' => 96, 'cart' => 122, 'table' => 146, 'place' => 208, 'sig' => 228]
        : ['cert' => 82, 'cart' => 110, 'table' => 135, 'place' => 202, 'sig' => 226]);
    $tbd = '<span class="fxc-tbd">À PRÉCISER / <i>TO BE SPECIFIED</i></span>';
    $rows = [
        ["N° d'Adhésion", 'Membership No.', '<b>'.e($membershipNo).'</b>'],
        [$v['registration_fr'], $v['registration_en'], $registration !== null ? e($registration) : $tbd],
        ['NIU', 'Tax Identification No.', $niuMasked !== null ? e($niuMasked) : $tbd],
        ['Secteur', 'Sector', $sector !== null ? e(mb_strtoupper($sector)) : $tbd],
        ['Siège Social', 'Registered Office', $seat !== null ? e(mb_strtoupper($seat)) : $tbd],
        ['Représentée par', 'Represented by', e(mb_strtoupper($representative))],
        ['Qualité', 'Capacity', $capacity !== null ? e(mb_strtoupper($capacity)) : 'DIRIGEANT / <i>MANAGING DIRECTOR</i>'],
        ["Date d'Admission", 'Admission Date', '<b>'.e($admittedFr).'</b>'],
        ['Validité', 'Validity', '<b>'.e($validityFr).'</b><br><i class="fxc-en">'.e($validityEn).'</i>'],
        ['Catégorie', 'Category', '<b>'.e(mb_strtoupper($inst || str_starts_with($v['title_fr'], 'Membre') ? $v['title_fr'] : 'Membre '.$v['title_fr'])).'</b>'.($plate ? '<br><i class="fxc-en">'.e(mb_strtoupper($v['title_en'])).'</i>' : ' / <i>'.e(mb_strtoupper($v['title_en'])).'</i>')],
    ];
    $nameSize = mb_strlen($holder) > 34 ? 17 : (mb_strlen($holder) > 24 ? 21 : 26);
@endphp
<div class="fxc-sheet fxc-v-{{ $variantKey }}">
    <img class="fxc-frame" src="{{ $art[$inst ? 'institutional' : 'classic'] }}" alt="">

    @if (! $inst)
        {{-- ===== Classic layout (standard / micro / startup / cooperative / honorary) ===== --}}
        <img class="fxc-emblem" src="{{ $art['emblem'] }}" alt="FECAPME">
        <div class="fxc-wordmark"><span class="fxc-fe">FE</span><span class="fxc-capme">CAPME</span></div>
        <div class="fxc-fedname">FÉDÉRATION CAMEROUNAISE DES PETITES<br>ET MOYENNES ENTREPRISES</div>
        <div class="fxc-fedname-en">CAMEROONIAN FEDERATION OF SMALL AND MEDIUM SIZED ENTERPRISES</div>
        <img class="fxc-holo" src="{{ $art['hologram'] }}" alt="Hologramme FECAPME">

        <div class="fxc-title">C<small>ERTIFICAT</small> D'A<small>DHÉSION</small></div>
        <div class="fxc-star">&#9733;</div>
        <div class="fxc-subtitle">M<small>EMBERSHIP</small> &nbsp; C<small>ERTIFICATE</small></div>

        @if ($plate && ! $honor)
            <div class="fxc-cat" style="color: {{ $v['accent'] }}">
                <span class="fxc-orn">&#10070;&#9472;&#9472;&#9472;</span>
                {{ mb_strtoupper($v['title_fr']) }}
                <span class="fxc-orn">&#9472;&#9472;&#9472;&#10070;</span>
            </div>
            <div class="fxc-cat-en">{{ mb_strtoupper($v['title_en']) }}</div>
        @endif

        <div class="fxc-cert" style="top: {{ $y['cert'] }}mm">
            <b>La Fédération Camerounaise des Petites et Moyennes Entreprises (FECAPME)</b><br>
            certifie que {{ $v['entity_fr'] }} ci-dessous est dûment admise en qualité de membre{{ $honor ? ' honoraire / spécial' : '' }}.<br>
            <i>The Cameroonian Federation of Small and Medium Sized Enterprises (FECAPME)<br>
            hereby certifies that {{ $v['entity_en'] }} below is duly admitted as {{ $honor ? 'an honorary / special' : 'a' }} member.</i>
        </div>

        @if ($honor)
            <div class="fxc-honor">
                <div class="fxc-honor-fr">M<small>EMBRE</small> H<small>ONORAIRE</small> / S<small>PÉCIAL</small></div>
                <div class="fxc-honor-en">HONORARY / SPECIAL MEMBER</div>
            </div>
        @endif

        @unless ($honor)<img class="fxc-cartouche-art" style="top: {{ $y['cart'] }}mm" src="{{ $art['cartouche'] }}" alt="">@endunless
        <div class="fxc-cartouche" style="top: {{ $y['cart'] }}mm">
            <div class="fxc-holder" style="font-size: {{ $nameSize }}pt">{{ mb_strtoupper($holder) }}</div>
            <div class="fxc-holder-sub">&#8212;&#8212; RAISON SOCIALE · LEGAL NAME &#8212;&#8212;</div>
        </div>

        <table class="fxc-data{{ $plate ? ' fxc-tight' : '' }}" style="top: {{ $y['table'] }}mm">
            @foreach ($rows as [$fr, $en, $value])
                <tr><th><b>{{ $fr }}</b> / <i>{{ $en }} :</i></th><td>{!! $value !!}</td></tr>
            @endforeach
        </table>

        <div class="fxc-place" style="top: {{ $y['place'] }}mm">
            <b>{{ $place }}, le</b> <u>&nbsp;{{ $issuedDay }}&nbsp;</u><br>
            <i>{{ $place }}, on</i> <u>&nbsp;{{ $issuedDay }}&nbsp;</u>
        </div>

        @foreach (['president' => [16, 'Le Président National', 'The National President'], 'secretary' => [124, 'Le Secrétaire Général', 'The General Secretary']] as $role => [$x, $fr, $en])
            <div class="fxc-sig" style="left: {{ $x }}mm; top: {{ $y['sig'] }}mm">
                <b>{{ $fr }}</b><br><i>{{ $en }}</i>
                <div class="fxc-sig-ink">
                    @if ($signatories[$role]['image'])
                        <img src="{{ $signatories[$role]['image'] }}" alt="">
                    @endif
                </div>
                <div class="fxc-sig-line">{{ $signatories[$role]['name'] ?? 'Nom et Prénom' }}</div>
            </div>
        @endforeach

        <img class="fxc-seal" style="top: {{ $y['sig'] - 14 }}mm" src="{{ $art['seal'] }}" alt="Sceau officiel FECAPME">

        <div class="fxc-serial">N° de Série / <i>Serial No. :</i> <span>{{ $serialShort }}</span></div>
        <div class="fxc-barcode">
            @if ($inline)
                {!! \App\Support\Code128::svg($serial, '#111111', 40) !!}
            @else
                <img src="{{ $barcodeSvg }}" alt="">
            @endif
        </div>
        <div class="fxc-barcode-text">{{ $serial }}</div>

        <div class="fxc-qr">
            @if ($inline)
                <span role="img" aria-label="QR code linking to {{ $verifyUrl }}">{!! \App\Support\Qr::svg($verifyUrl, '#111111') !!}</span>
            @else
                <img src="{{ $qrSvg }}" alt="QR">
            @endif
        </div>
        <div class="fxc-verify"><b>Vérification</b> / <i>Verification</i><br>
            <span class="fxc-caps">SCANNER POUR VÉRIFIER<br>LA VALIDITÉ DE CE CERTIFICAT</span><br>
            <i class="fxc-caps">Scan to verify<br>the validity of this certificate</i></div>
        <div class="fxc-micro">{{ $micro }}</div>
    @else
        {{-- ===== Institutional / corporate partner layout ===== --}}
        <div class="fxi-rep">RÉPUBLIQUE DU CAMEROUN<br>REPUBLIC OF CAMEROON</div>
        <table class="fxi-flag"><tr><td style="background:#007A3D"></td><td style="background:#CE1126;color:#FCD116">&#9733;</td><td style="background:#FCD116"></td></tr></table>
        <div class="fxi-motto">Paix – Travail – Patrie<br><i>Peace – Work – Fatherland</i></div>
        <div class="fxi-no">N° {{ $serial }}</div>
        <div class="fxi-slogan">UNE PME FORTE<br>POUR UN CAMEROUN<br>PLUS PROSPÈRE<br><br>A STRONG SME SECTOR<br>FOR A MORE PROSPEROUS<br>CAMEROON</div>
        <img class="fxi-emblem" src="{{ $art['emblem'] }}" alt="FECAPME">
        <div class="fxi-word">FECAPME</div>
        <div class="fxi-fed">FÉDÉRATION CAMEROUNAISE DES PETITES<br>ET MOYENNES ENTREPRISES</div>
        <div class="fxi-fed-en">CAMEROONIAN FEDERATION OF SMALL<br>AND MEDIUM SIZED ENTERPRISES</div>

        <div class="fxi-plate">
            <div class="fxi-plate-fr">C<small>ERTIFICAT</small> D'A<small>DHÉSION</small></div>
            <div class="fxi-plate-en">MEMBERSHIP CERTIFICATE</div>
        </div>
        <div class="fxi-badge" style="background: {{ $v['accent'] }}">
            <div class="fxi-badge-fr">{{ mb_strtoupper($v['title_fr']) }}</div>
            <div class="fxi-badge-en">{{ mb_strtoupper($v['title_en']) }}</div>
        </div>

        <div class="fxi-text">La Fédération Camerounaise des Petites et Moyennes Entreprises (FECAPME)<br>certifie que / <i>certifies that</i></div>
        <div class="fxi-holder" style="font-size: {{ $nameSize }}pt">{{ mb_strtoupper($holder) }}</div>
        <div class="fxi-text2">est dûment enregistrée en qualité de Partenaire Institutionnel de la FECAPME<br>pour la période indiquée ci-dessous.<br>
            <i>is duly registered as an Institutional / Corporate Partner Member of FECAPME<br>for the period indicated below.</i></div>

        <table class="fxi-data">
            @foreach ($rows as [$fr, $en, $value])
                <tr><th><b>{{ $fr }}</b> / <i>{{ $en }}</i></th><td class="fxi-colon">:</td><td>{!! $value !!}</td></tr>
            @endforeach
        </table>

        <img class="fxi-seal" src="{{ $art['seal'] }}" alt="Sceau officiel FECAPME">
        <table class="fxi-ribbon"><tr><td style="background:#007A3D"></td><td style="background:#CE1126;color:#FCD116">&#9733;</td><td style="background:#FCD116"></td></tr></table>

        <div class="fxi-sig">
            <b>Le Président National</b><br><i>The National President</i>
            <div class="fxc-sig-ink">
                @if ($signatories['president']['image'])
                    <img src="{{ $signatories['president']['image'] }}" alt="">
                @endif
            </div>
            <div class="fxc-sig-line"><b>{{ $signatories['president']['name'] ?? 'Nom et Prénom' }}</b></div>
        </div>
        <img class="fxi-holo" src="{{ $art['hologram'] }}" alt="Hologramme FECAPME">
        <div class="fxi-barcode">
            @if ($inline)
                {!! \App\Support\Code128::svg($serial, '#111111', 40) !!}
            @else
                <img src="{{ $barcodeSvg }}" alt="">
            @endif
        </div>
        <div class="fxi-barcode-text">{{ $serial }}</div>

        <div class="fxi-qr">
            @if ($inline)
                <span role="img" aria-label="QR code linking to {{ $verifyUrl }}">{!! \App\Support\Qr::svg($verifyUrl, '#111111') !!}</span>
            @else
                <img src="{{ $qrSvg }}" alt="QR">
            @endif
        </div>
        <div class="fxi-verify">VÉRIFIER L'AUTHENTICITÉ<br>SCANNER LE CODE QR<br><i>VERIFY AUTHENTICITY · Scan to verify</i></div>
        <div class="fxi-micro">{{ $micro }}</div>
    @endif
</div>
