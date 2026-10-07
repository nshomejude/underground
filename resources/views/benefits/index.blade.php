<x-account.shell title="Member Benefits" active="benefits">
    @vite('resources/css/fx/directory.css')
    <div class="fx-directory-theme">
    <header class="ac-top">
        <div>
            <p class="ac-eyebrow">Member Benefits</p>
            <h1>Partner offers for members</h1>
            <p class="ac-sub">Discounts and services negotiated by FECAPME with partner businesses.</p>
        </div>
        <nav aria-label="Benefits sections">
            <a class="ac-btn" href="{{ route('account.benefits') }}"><x-icon name="credit-card" class="ac-bi" /> My vouchers</a>
        </nav>
    </header>

    @if (session('benefit_error'))
        <p class="ac-flash ac-flash-warn" role="alert">{{ session('benefit_error') }}</p>
    @endif

    @if ($category)
        <p class="ac-note">Category: <strong>{{ $category }}</strong> &middot; <a class="ac-link" href="{{ route('benefits.index') }}">Show all</a></p>
    @endif

    @if ($benefits === [])
        <div class="ac-panel">
            <h2 class="ac-h">No benefits open right now</h2>
            <p class="ac-lead">New partner offers are added regularly. Check back soon.</p>
        </div>
    @else
        <ul class="ac-stack">
            @foreach ($benefits as $b)
                <li class="ac-panel">
                    <p class="ac-eyebrow">{{ $b['partner']['name'] }} &middot; <a class="ac-link" href="{{ route('benefits.index', ['category' => $b['category']]) }}">{{ $b['category'] }}</a></p>
                    <h2 class="ac-h"><a class="ac-link" href="{{ route('benefits.show', $b['slug']) }}">{{ $b['title'] }}</a></h2>
                    <p class="ac-lead">{{ $b['summary'] }}</p>
                    <p class="ac-hint">
                        @if ($b['eligibility']['eligible'])
                            Available to you
                        @else
                            {{ $b['eligibility']['message'] }}
                        @endif
                        @if ($b['remaining'] !== null) &middot; {{ $b['remaining'] }} left @endif
                        @if ($b['ends_at']) &middot; until {{ \Illuminate\Support\Carbon::parse($b['ends_at'])->format('j M Y') }} @endif
                    </p>
                </li>
            @endforeach
        </ul>
        @if ($meta['has_more'])
            <p><a class="ac-btn" href="{{ route('benefits.index', array_filter(['category' => $category, 'cursor' => $meta['next_cursor']])) }}">More benefits</a></p>
        @endif
    @endif
    </div>
</x-account.shell>
