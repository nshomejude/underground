<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <x-seo-head :title="__('certificates.page_title')" :description="__('certificates.page_description')" :site-setting="app(\Domain\Content\Repositories\SiteSettingRepository::class)->current()" />

    @include('certificates.partials.membership-style', ['inline' => true])
    <style>
        @page { size: A4 portrait; margin: 0; }
        .fxc-page { margin: 0; background: #1f2a24; min-height: 100vh; font-family: "Source Sans 3", system-ui, sans-serif; }
        .fxc-ui { display: flex; gap: 10px; justify-content: center; align-items: center; padding: 14px 16px; flex-wrap: wrap; }
        .fxc-ui a, .fxc-ui button { font: 600 14px/1 "Source Sans 3", system-ui, sans-serif; letter-spacing: .04em; padding: 12px 18px; min-height: 44px; border: 1px solid #CD911A; background: #003726; color: #FBF8EE; cursor: pointer; border-radius: 6px; text-decoration: none; display: inline-flex; align-items: center; }
        .fxc-ui a:hover, .fxc-ui button:hover, .fxc-ui a:focus-visible, .fxc-ui button:focus-visible { background: #CD911A; color: #00231D; outline: 2px solid #FBF8EE; outline-offset: 2px; }
        .fxc-stage { width: 100%; overflow: hidden; }
        .fxc-holder { width: 210mm; height: 297mm; transform-origin: top left; box-shadow: 0 20px 60px rgba(0,0,0,.45); }
        .fxc-note { color: #d9d4c7; text-align: center; font-size: 14px; padding: 16px 16px 28px; max-width: 760px; margin: 0 auto; }
        @media print {
            .fxc-page { background: #fff; }
            .fxc-ui, .fxc-note { display: none !important; }
            .fxc-holder { transform: none !important; margin: 0 !important; box-shadow: none; }
            .fxc-stage { height: auto !important; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body class="fxc-page">
    <nav class="fxc-ui" aria-label="{{ __('certificates.actions') }}">
        <a href="{{ route('account.show') }}">&larr; {{ __('certificates.back') }}</a>
        <a href="{{ route('account.certificate.pdf') }}">{{ __('certificates.download_pdf') }}</a>
        <button id="fxc-print" type="button">{{ __('certificates.print') }}</button>
    </nav>

    <main class="fxc-stage" id="fxc-stage">
        <h1 class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Certificate of Membership · {{ __('certificates.page_title') }}</h1>
        <div class="fxc-holder" id="fxc-holder">
            @include('certificates.partials.membership-sheet', ['inline' => true])
        </div>
    </main>
    <p class="fxc-note">{{ __('certificates.note', ['holder' => $holder, 'tier' => $variant['title_fr'], 'serial' => $serial]) }}</p>

    <script>
        (function () {
            var h = document.getElementById('fxc-holder'), st = document.getElementById('fxc-stage');
            function fit() {
                var s = Math.min(1.4, (innerWidth - 32) / h.offsetWidth);
                h.style.transform = 'scale(' + s + ')';
                h.style.marginLeft = Math.max(16, (innerWidth - h.offsetWidth * s) / 2) + 'px';
                st.style.height = (h.offsetHeight * s + 16) + 'px';
            }
            addEventListener('resize', fit); fit();
            document.getElementById('fxc-print').onclick = function () { print(); };
        })();
    </script>
</body>
</html>
