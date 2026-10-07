<x-account.shell :title="$company['name']" active="companies">
    @include('companies.partials.styles')
    <header class="ac-top"><div><p class="ac-eyebrow"><a href="{{ route('companies.index') }}">Company registry</a></p><h1>{{ $company['name'] }}</h1></div></header>

    <div class="ac-narrow">
        <div class="ac-panel ac-stack">
            <div class="ac-ph">
                @if ($company['logo_url'])<img src="{{ $company['logo_url'] }}" alt="" width="40" height="40">@else<x-icon name="building-2" class="ac-pi" />@endif
                <h3 class="ac-h3">Overview</h3>
            </div>
            @if ($company['description'])<p class="ac-lead">{{ $company['description'] }}</p>@endif
            <ul class="ac-list">
                @if ($company['legal_name'] !== $company['name'])<li class="ac-row"><span><b>Legal name</b><br>{{ $company['legal_name'] }}</span></li>@endif
                <li class="ac-row"><span><b>Location</b><br>{{ collect([$company['city'], $company['region_name']])->filter()->implode(', ') ?: '-' }}</span></li>
                @if ($company['sectors'])<li class="ac-row"><span><b>Sectors</b><br>{{ collect($company['sectors'])->pluck('name')->implode(', ') }}</span></li>@endif
                @if ($company['size_band'] || $company['employees_count'])<li class="ac-row"><span><b>Size</b><br>{{ $company['size_band'] }}@if ($company['employees_count']) · {{ $company['employees_count'] }} employees @endif</span></li>@endif
                @if ($company['founded_year'])<li class="ac-row"><span><b>Founded</b><br>{{ $company['founded_year'] }}</span></li>@endif
                @if ($company['website'])<li class="ac-row"><span><b>Website</b><br><a href="{{ $company['website'] }}" rel="noopener nofollow" target="_blank">{{ $company['website'] }}</a></span></li>@endif
            </ul>
        </div>

        <div class="ac-panel ac-stack">
            <div class="ac-ph"><x-icon name="briefcase" class="ac-pi" /><h3 class="ac-h3">Products and services</h3></div>
            @forelse ($offerings as $o)
                <p><b>{{ $o['name'] }}</b>@if ($o['price_from_minor']) · from {{ \Shared\Money\Money::format((int) $o['price_from_minor'], $o['currency'] ?? 'XAF') }}@endif<br><small class="co-muted">{{ $o['description'] }}</small></p>
            @empty
                <p class="co-muted">No published products or services.</p>
            @endforelse
        </div>

        <div class="ac-panel ac-stack">
            <div class="ac-ph"><x-icon name="users" class="ac-pi" /><h3 class="ac-h3">People and branches</h3></div>
            @forelse ($people as $p)
                <p><b>{{ $p['full_name'] }}</b> · {{ $p['title'] ?: ucfirst((string) $p['role']) }}</p>
            @empty
                <p class="co-muted">No public contacts.</p>
            @endforelse
            @foreach ($branches as $b)
                <p><x-icon name="map-pin" /> {{ $b['name'] }}@if ($b['is_headquarters']) (HQ)@endif · {{ collect([$b['city'], $b['region']])->filter()->implode(', ') }}</p>
            @endforeach
        </div>
    </div>
</x-account.shell>
