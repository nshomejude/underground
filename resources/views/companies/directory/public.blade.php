{{-- Guest view of an opted-in company: public card fields only (no contacts, documents or financials). --}}
<x-layout :title="$company['name']" :description="__('directory.lead')">
    @vite('resources/css/fx/directory.css')
    <div class="fx-directory">
        <div class="fx-directory-wrap">
            <a class="fx-directory-crumb" href="{{ route('companies.index') }}"><x-icon name="arrow-left" />{{ __('directory.back') }}</a>

            <header class="fx-directory-hero">
                <div class="fx-directory-logo">
                    @if ($company['logo_url'])<img src="{{ $company['logo_url'] }}" alt="" width="40" height="40">@else<x-icon name="building-2" />@endif
                </div>
                <div>
                    <h1>{{ $company['name'] }}</h1>
                    <p>{{ collect([$company['city'], $company['region_name']])->filter()->implode(', ') }}</p>
                </div>
                <span class="fx-directory-badge" style="margin-left:auto;background:var(--d-gold)"><x-icon name="badge-check" />{{ __('directory.verified') }}</span>
            </header>

            <section class="fx-directory-panel">
                <dl class="fx-directory-dl">
                    @if ($company['sectors'])<dt>{{ __('directory.sectors') }}</dt><dd>{{ collect($company['sectors'])->pluck('name')->implode(', ') }}</dd>@endif
                    <dt>{{ __('directory.location') }}</dt><dd>{{ $company['region_name'] ?: '-' }}</dd>
                    @if ($company['member_since'])<dt>{{ __('directory.verified') }}</dt><dd>{{ __('directory.member_since', ['year' => $company['member_since']]) }}</dd>@endif
                </dl>
                <p class="fx-directory-note" style="margin-top:16px">{{ __('directory.join_cta') }} @guest<a href="{{ route('login') }}"><b>{{ __('directory.sign_in') }}</b></a>@endguest</p>
            </section>
        </div>
    </div>
</x-layout>
