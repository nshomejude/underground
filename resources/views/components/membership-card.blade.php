{{--
    The FECAPME membership card (Premium_Membership_Card_Front_and_Back mockup).

    layout="flip" (default)  CR80 (1.586:1) front/back with a pure-CSS flip and
                             UV-inspection mode (hidden checkboxes + labels).
                             Used on "Ma carte de membre", the account page and
                             the public sample-cards page.
    layout="compact"         The small card of the member dashboard mockup.

    The faces mirror the print PDF (resources/views/fees/membership-card.blade.php):
    positions are in card millimetres via --u (1 mm = 100cqw / 85.6), so the
    on-screen card and the printed card share one geometry. Styles live in
    resources/css/fx/card.css; art in public/images/fx/card (docs/design/card_art.py).

    Props: variant, name, representative, representativeTitle, tier, memberId,
    issuedOn, validThrough, status, statusTone, verifyUrl, serial,
    + layout, company, downloadUrl, fullscreenUrl.
--}}
@props([
    'variant' => 'individual',
    'name',
    'representative' => null,
    'representativeTitle' => null,
    'tier',
    'memberId',
    'issuedOn',
    'validThrough',
    'status' => 'Active',
    'statusTone' => 'success',
    'verifyUrl' => null,
    'serial' => null,
    'layout' => 'flip',
    'company' => null,
    'downloadUrl' => null,
    'fullscreenUrl' => null,
])

@php
    $isOrganisation = $variant === 'organisation';
    $holder = $isOrganisation ? ($representative ?? $name) : $name;
    $company ??= $name;
    $flipId = 'membership-card-'.\Illuminate\Support\Str::random(10);
    $uvId = 'membership-card-uv-'.\Illuminate\Support\Str::random(10);

    $frDate = fn ($d) => ucwords(\Illuminate\Support\Carbon::instance($d)->locale('fr')->translatedFormat('d F Y'));
    $joined = $frDate($issuedOn);
    $until = $frDate($validThrough);

    $verifyUrl ??= url('/verify/preview');
    $serial ??= 'FEC-'.$issuedOn->format('Y').'-'.substr(preg_replace('/\D/', '', $memberId), -6);
    $qrSvg = \App\Support\Qr::svg($verifyUrl);
    $publicVerify = rtrim((string) config('app.url'), '/').'/verify';
    $settings = app(\Domain\Content\Repositories\SiteSettingRepository::class)->current();
    $site = preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/'));
    // Same auto-fit as the print card; the QR + hologram column stays clear.
    $fit = \Infrastructure\Fees\MembershipCardIssuer::fitCompany($company, 41.0, 0.74);
    $address = $settings->contactAddress ?: config('certificates.card.address');
    $art = fn (string $f) => asset('images/fx/card/'.$f);
@endphp

@if ($layout === 'compact')
<div {{ $attributes->merge(['class' => 'fx-card fx-card--compact']) }}>
    <div class="fx-card-cmp" role="group" aria-label="{{ __('card.aria', ['tier' => $tier->name, 'holder' => $holder]) }}">
        <div class="fx-card-cmp-head">
            <img src="{{ asset('images/brand/fecapme-emblem-128.png') }}" alt="" class="fx-card-cmp-emblem">
            <div class="fx-card-cmp-brand">
                <b>FECAPME</b>
                <span>Fédération camerounaise des petites et moyennes entreprises</span>
            </div>
            <div class="fx-card-cmp-kind"><span>CARTE DE MEMBRE</span><span>MEMBERSHIP CARD</span></div>
        </div>
        <div class="fx-card-cmp-body">
            <img src="{{ $art('monument.png') }}" alt="" class="fx-card-cmp-art">
            <div class="fx-card-cmp-info">
                <strong>{{ $company }}</strong>
                <span class="fx-card-cmp-id">{{ $memberId }}</span>
                <span>{{ __('card.category') }} : {{ $tier->name }}</span>
                <span>{{ __('card.valid_until') }} : {{ $until }}</span>
            </div>
            <div class="fx-card-cmp-qr" aria-hidden="true">{!! $qrSvg !!}</div>
        </div>
        <div class="fx-card-cmp-foot"><i class="g"></i><i class="r"></i><i class="y"></i><span>{{ mb_strtoupper(__('card.motto')) }}</span></div>
    </div>
    @if ($downloadUrl || $fullscreenUrl)
        <div class="fx-card-actions">
            @if ($downloadUrl)<a href="{{ $downloadUrl }}" class="fx-card-btn fx-card-btn--solid"><x-icon name="download" /> {{ __('card.download') }}</a>@endif
            @if ($fullscreenUrl)<a href="{{ $fullscreenUrl }}" class="fx-card-btn"><x-icon name="maximize" /> {{ __('card.fullscreen') }}</a>@endif
        </div>
    @endif
</div>
@else
<div
    {{ $attributes->merge(['class' => 'fx-card fx-card--flip mc']) }}
    role="group"
    aria-label="{{ __('card.aria', ['tier' => $tier->name, 'holder' => $holder]) }}"
>
    <input type="checkbox" id="{{ $flipId }}" class="fx-card-flip-input sr-only" aria-label="{{ __('card.flip_aria') }}">
    <input type="checkbox" id="{{ $uvId }}" class="fx-card-uv-input sr-only" aria-label="{{ __('card.uv_aria') }}">

    <div class="fx-card-stage">
        {{-- ================================ FRONT ================================ --}}
        <div class="fx-card-face fx-card-front">
            <img class="fx-l" src="{{ $art('front-panel.png') }}" alt="" style="left:0;top:0;width:calc(var(--u)*28.05);height:100%">
            <img class="fx-l" src="{{ $art('monument.png') }}" alt="" style="left:calc(var(--u)*61.6);top:calc(var(--u)*3.6);width:calc(var(--u)*12.4);opacity:.12">
            <img class="fx-l" src="{{ asset('images/brand/fecapme-emblem-256.png') }}" alt="" style="left:calc(var(--u)*6.9);top:calc(var(--u)*3.2);width:calc(var(--u)*11.6)">
            <span class="fx-l fx-card-word">FECAPME</span>
            <span class="fx-l fx-card-fed" style="top:calc(var(--u)*20.2)">Fédération camerounaise<br>des petites et moyennes<br>entreprises</span>
            <i class="fx-l fx-card-rule" style="left:calc(var(--u)*2.6);top:calc(var(--u)*25.7);width:calc(var(--u)*18.6)"></i>
            <span class="fx-l fx-card-fed fx-card-fed--en" style="top:calc(var(--u)*26.5)">Cameroonian federation<br>of small and medium<br>sized enterprises</span>
            <img class="fx-l" src="{{ $art('chip.png') }}" alt="" style="left:calc(var(--u)*6.3);top:calc(var(--u)*36.2);width:calc(var(--u)*8.3)">

            <span class="fx-l fx-card-rep">République du Cameroun<br>Republic of Cameroon</span>
            <img class="fx-l" src="{{ $art('flag-cm.png') }}" alt="" style="left:calc(var(--u)*74);top:calc(var(--u)*5.6);width:calc(var(--u)*8.2)">

            <span class="fx-l fx-card-title">CARTE DE MEMBRE</span>
            <span class="fx-l fx-card-sub">MEMBERSHIP CARD</span>
            <i class="fx-l fx-card-rule" style="left:calc(var(--u)*30.6);top:calc(var(--u)*15.6);width:calc(var(--u)*17)"></i>

            <span class="fx-l fx-card-lbl" style="top:calc(var(--u)*19.2)"><b>Entreprise</b> / <i>Company</i></span>
            <span class="fx-l fx-card-company" style="top:calc(var(--u)*21.5);font-size:calc(var(--pt)*{{ $fit['size'] }})">{!! collect($fit['lines'])->map(fn ($l) => e($l))->implode('<br>') !!}</span>
            <span class="fx-l fx-card-lbl" style="top:calc(var(--u)*27.4)"><b>N° de membre</b> / <i>Member No.</i></span>
            <span class="fx-l fx-card-val" style="top:calc(var(--u)*29.6)">{{ $memberId }}</span>
            <span class="fx-l fx-card-lbl" style="top:calc(var(--u)*34.4)"><b>Catégorie</b> / <i>Category</i></span>
            <span class="fx-l fx-card-val" style="top:calc(var(--u)*36.6)">{{ $tier->name }}</span>
            <span class="fx-l fx-card-lbl" style="top:calc(var(--u)*40.6)"><b>Date d'adhésion</b> / <i>Membership Date</i></span>
            <span class="fx-l fx-card-val fx-card-val--sm" style="top:calc(var(--u)*42.6)">{{ $joined }}</span>
            <span class="fx-l fx-card-lbl" style="top:calc(var(--u)*46.2)"><b>Validité</b> / <i>Validity</i></span>
            <span class="fx-l fx-card-val fx-card-val--sm" style="top:calc(var(--u)*48.2)">{{ $joined }} – {{ $until }}</span>

            <span class="fx-l fx-card-qr">{!! $qrSvg !!}</span>
            <img class="fx-l fx-card-holo" src="{{ $art('hologram.png') }}" alt="">

            <div class="fx-card-uv-wash" aria-hidden="true"></div>
            <span class="fx-l fx-card-uv fx-card-uv-mark" aria-hidden="true">FECAPME · AUTHENTIQUE</span>
        </div>

        {{-- ================================ BACK ================================ --}}
        <div class="fx-card-face fx-card-back">
            <img class="fx-l" src="{{ $art('cameroon-map.png') }}" alt="" style="left:calc(var(--u)*72.4);top:calc(var(--u)*31.6);width:calc(var(--u)*13)">
            <img class="fx-l" src="{{ $art('back-band.png') }}" alt="" style="left:0;top:0;width:100%;height:calc(var(--u)*7.7)">
            <span class="fx-l fx-card-bword">FECAPME</span>
            <span class="fx-l fx-card-motto">Une PME forte pour un Cameroun plus prospère<br>A strong SME sector for a more prosperous Cameroon</span>

            <img class="fx-l" src="{{ $art('douala.png') }}" alt="" style="left:calc(var(--u)*.2);top:calc(var(--u)*10.6);width:calc(var(--u)*29.4)">
            <span class="fx-l fx-card-city"><b>DOUALA</b><small>Capitale économique<br>Economic capital</small></span>

            <div class="fx-l fx-card-terms">
                <b>CONDITIONS D'UTILISATION</b>
                <ol>
                    <li>Cette carte est personnelle et non transférable.</li>
                    <li>Elle atteste de l'adhésion de l'entreprise à la FECAPME.</li>
                    <li>Toute utilisation frauduleuse est strictement interdite.</li>
                    <li>En cas de perte, veuillez contacter la FECAPME.</li>
                </ol>
                <b>TERMS OF USE</b>
                <ol class="en">
                    <li>This card is personal and non-transferable.</li>
                    <li>It certifies the company's membership in FECAPME.</li>
                    <li>Any fraudulent use is strictly prohibited.</li>
                    <li>If lost, please contact FECAPME.</li>
                </ol>
            </div>
            <i class="fx-l fx-card-vrule fx-card-vrule--back"></i>
            <div class="fx-l fx-card-verify">
                <b>VÉRIFICATION / VERIFICATION</b>
                <span>Scannez le QR code ou visitez :</span>
                <strong>{{ $publicVerify }}</strong>
                <em>Scan the QR code or visit:</em>
                <span>{{ $publicVerify }}</span>
            </div>
            <span class="fx-l fx-card-barcode">{!! \App\Support\Code128::svg(preg_replace('/[^\x20-\x7E]/', '', \Illuminate\Support\Str::ascii($memberId)) ?: 'FECAPME', '#111111', 40) !!}</span>
            <span class="fx-l fx-card-barnum">{{ $memberId }}</span>

            <div class="fx-l fx-card-foot">
                <span><x-icon name="globe" /> {{ $site }}</span>
                <span><x-icon name="mail" /> {{ $settings->contactEmail }}</span>
                @if ($settings->contactPhone)<span><x-icon name="phone" /> {{ $settings->contactPhone }}</span>@endif
                <span><x-icon name="map-pin" /> {{ $address }}</span>
            </div>

            <div class="fx-card-uv-wash" aria-hidden="true"></div>
            <span class="fx-l fx-card-uv fx-card-uv-mark" aria-hidden="true">{{ $serial }}</span>
        </div>
    </div>

    <div class="fx-card-controls">
        <label for="{{ $flipId }}" class="fx-card-l-back"><x-icon name="rotate-cw" /> {{ __('card.view_back') }}</label>
        <label for="{{ $flipId }}" class="fx-card-l-front"><x-icon name="rotate-cw" /> {{ __('card.view_front') }}</label>
        <label for="{{ $uvId }}" class="fx-card-l-uv"><x-icon name="flashlight" /> {{ __('card.uv_off') }}</label>
        <label for="{{ $uvId }}" class="fx-card-l-uvon"><x-icon name="flashlight" /> {{ __('card.uv_on') }}</label>
        @if ($downloadUrl)<a href="{{ $downloadUrl }}" class="fx-card-btn fx-card-btn--solid"><x-icon name="download" /> {{ __('card.download') }}</a>@endif
        @if ($fullscreenUrl)<a href="{{ $fullscreenUrl }}" class="fx-card-btn"><x-icon name="maximize" /> {{ __('card.fullscreen') }}</a>@endif
    </div>
</div>
@endif
