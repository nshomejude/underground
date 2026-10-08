{{-- Official FECAPME printable document on A4 letterhead: logo header, green/gold rule,
     seal watermark, bilingual footer with contacts. Standalone HTML (no Vite) so it prints
     and converts to PDF anywhere. Props: title, back (url), landscape (bool), watermark (bool). --}}
@props(['title', 'back' => null, 'landscape' => false, 'watermark' => true])
@php
    $org = config('documents');
    $css = @file_get_contents(resource_path('css/fx/documents.css')) ?: '';
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} | FECAPME</title>
    <style>{!! $css !!}</style>
    @if ($landscape)
        <style>@page { size: A4 landscape; }</style>
    @endif
</head>
<body class="fx-documents-body">
    <nav class="fx-documents-bar" aria-label="{{ __('documents.print') }}">
        @if ($back)
            <a href="{{ $back }}">&larr; {{ __('documents.back') }}</a>
        @endif
        <button type="button" onclick="window.print()">{{ __('documents.print') }}</button>
    </nav>

    <article class="fx-documents-page {{ $landscape ? 'fx-documents-page--landscape' : '' }}">
        @if ($watermark)
            <img class="fx-documents-watermark" src="{{ asset('images/brand/seal-variants/fecapme-seal-official-512.png') }}" alt="" aria-hidden="true">
        @endif

        <header class="fx-documents-head">
            <img class="fx-documents-head__logo" src="{{ asset('images/brand/fecapme-logo-horizontal-480.png') }}" alt="FECAPME">
            <div class="fx-documents-head__org">
                {{ $org['legal_name'] }}
                <span>{{ trans('documents.motto', [], 'en') }}</span>
            </div>
        </header>
        <div class="fx-documents-rule" role="presentation"></div>

        <main class="fx-documents-main">
            {{ $slot }}
        </main>

        <footer class="fx-documents-foot">
            <div>
                <b>{{ $org['legal_name'] }}</b><br>
                {{ $org['address'] }} &middot; <a href="mailto:{{ $org['email'] }}">{{ $org['email'] }}</a>@if ($org['phone']) &middot; {{ $org['phone'] }}@endif &middot; {{ $org['website'] }}
            </div>
            <div style="text-align:right">
                {{ trans('documents.page_footer', ['name' => 'FECAPME'], 'fr') }}<br>
                {{ trans('documents.page_footer', ['name' => 'FECAPME'], 'en') }}
            </div>
        </footer>
    </article>
</body>
</html>
