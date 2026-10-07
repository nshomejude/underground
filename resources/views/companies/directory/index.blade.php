<x-account.shell title="Companies" active="companies">
    @include('companies.partials.styles')
    <header class="ac-top"><div><p class="ac-eyebrow">Member Network</p><h1>Company registry</h1></div></header>

    <div class="ac-narrow">
        <form method="GET" action="{{ route('companies.index') }}" class="ac-panel">
            <div class="co-grid">
                <label class="co-field">Search<input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Name, city, product"></label>
                <label class="co-field">Sector
                    <select name="sector"><option value="">All sectors</option>@foreach ($sectors as $slug => $name)<option value="{{ $slug }}" @selected($filters['sector'] === $slug)>{{ $name }}</option>@endforeach</select>
                </label>
                <label class="co-field">Region
                    <select name="region"><option value="">All regions</option>@foreach ($regions as $key => $name)<option value="{{ $key }}" @selected($filters['region'] === $key)>{{ $name }}</option>@endforeach</select>
                </label>
            </div>
            @error('region')<p class="co-err">{{ $message }}</p>@enderror
            <div class="co-actions"><button class="ac-btn ac-fit" type="submit">Filter</button>@if (array_filter($filters))<a href="{{ route('companies.index') }}">Clear</a>@endif</div>
        </form>

        @if ($page['data'] === [])
            <div class="ac-panel ac-stack">
                <div class="ac-ph"><x-icon name="building-2" class="ac-pi" /><h3 class="ac-h3">No companies found</h3></div>
                <p class="ac-lead">No listed company matches these filters yet.</p>
            </div>
        @else
            <div class="ac-panel ac-stack">
                <ul class="ac-list">
                    @foreach ($page['data'] as $c)
                        <li class="ac-row">
                            <span>
                                <a href="{{ route('companies.show', $c['slug']) }}" data-company="{{ $c['slug'] }}"><b>{{ $c['name'] }}</b></a><br>
                                <small class="co-muted">{{ collect([$c['city'], $c['region_name']])->filter()->implode(', ') }}@if ($c['sectors']) · {{ collect($c['sectors'])->pluck('name')->take(3)->implode(', ') }}@endif</small>
                            </span>
                        </li>
                    @endforeach
                </ul>
                @if ($page['meta']['next_cursor'] ?? null)
                    <a class="ac-btn ac-fit" href="{{ route('companies.index', array_filter($filters) + ['cursor' => $page['meta']['next_cursor']]) }}">More companies</a>
                @endif
            </div>
        @endif
    </div>
</x-account.shell>
