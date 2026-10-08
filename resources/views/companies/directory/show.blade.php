<x-account.shell :title="$company['name']" active="companies">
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

            <div class="fx-directory-cols">
                <section class="fx-directory-panel">
                    <h2><x-icon name="building-2" />{{ __('directory.overview') }}</h2>
                    @if ($company['description'])<p class="fx-directory-lead" style="margin-bottom:16px">{{ $company['description'] }}</p>@endif
                    <dl class="fx-directory-dl">
                        @if ($company['legal_name'] !== $company['name'])<dt>{{ __('directory.legal_name') }}</dt><dd>{{ $company['legal_name'] }}</dd>@endif
                        <dt>{{ __('directory.location') }}</dt><dd>{{ collect([$company['city'], $company['region_name']])->filter()->implode(', ') ?: '-' }}</dd>
                        @if ($company['sectors'])<dt>{{ __('directory.sectors') }}</dt><dd>{{ collect($company['sectors'])->pluck('name')->implode(', ') }}</dd>@endif
                        @if ($company['size_band'] || $company['employees_count'])<dt>{{ __('directory.size') }}</dt><dd>{{ $company['size_band'] }}@if ($company['employees_count']) · {{ __('directory.employees', ['count' => $company['employees_count']]) }}@endif</dd>@endif
                        @if ($company['founded_year'])<dt>{{ __('directory.founded') }}</dt><dd>{{ $company['founded_year'] }}</dd>@endif
                        @if ($company['website'])<dt>{{ __('directory.website') }}</dt><dd><a href="{{ $company['website'] }}" rel="noopener nofollow" target="_blank">{{ $company['website'] }}</a></dd>@endif
                    </dl>
                </section>

                <div style="display:grid;gap:16px;align-content:start">
                    <section class="fx-directory-panel">
                        <h2><x-icon name="briefcase" />{{ __('directory.offerings') }}</h2>
                        @forelse ($offerings as $o)
                            <p class="fx-directory-item"><b>{{ $o['name'] }}</b>@if ($o['price_from_minor']) · {{ __('directory.from', ['price' => \Shared\Money\Money::format((int) $o['price_from_minor'], $o['currency'] ?? 'XAF')]) }}@endif<br><small class="fx-directory-meta">{{ $o['description'] }}</small></p>
                        @empty
                            <p class="fx-directory-meta">{{ __('directory.no_offerings') }}</p>
                        @endforelse
                    </section>

                    <section class="fx-directory-panel">
                        <h2><x-icon name="users" />{{ __('directory.people') }}</h2>
                        @forelse ($people as $p)
                            <p class="fx-directory-item"><b>{{ $p['full_name'] }}</b> · {{ $p['title'] ?: ucfirst((string) $p['role']) }}</p>
                        @empty
                            <p class="fx-directory-meta">{{ __('directory.no_people') }}</p>
                        @endforelse
                        @foreach ($branches as $b)
                            <p class="fx-directory-item"><x-icon name="map-pin" /> {{ $b['name'] }}@if ($b['is_headquarters']) ({{ __('directory.hq') }})@endif · {{ collect([$b['city'], $b['region']])->filter()->implode(', ') }}</p>
                        @endforeach
                    </section>
                </div>
            </div>
        </div>
    </div>
</x-account.shell>
