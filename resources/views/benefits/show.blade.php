<x-account.shell :title="$benefit['title']" active="benefits">
    @vite('resources/css/fx/directory.css')
    <div class="fx-directory-theme">
    <header class="ac-top">
        <div>
            <p class="ac-eyebrow">{{ $benefit['partner']['name'] }} &middot; {{ $benefit['category'] }}</p>
            <h1>{{ $benefit['title'] }}</h1>
            <p class="ac-sub">{{ $benefit['summary'] }}</p>
        </div>
        <nav aria-label="Benefits sections">
            <a class="ac-btn" href="{{ route('benefits.index') }}">All benefits</a>
        </nav>
    </header>

    @if (session('benefit_error'))
        <p class="ac-flash ac-flash-warn" role="alert">{{ session('benefit_error') }}</p>
    @endif

    <section class="ac-panel">
        @if ($benefit['description'])
            <p class="ac-lead">{!! nl2br(e($benefit['description'])) !!}</p>
        @endif
        <dl class="ac-list">
            @if ($benefit['value'] !== null)
                <div class="ac-row"><dt class="ac-label">Value</dt><dd>{{ $benefit['kind'] === 'discount_percent' ? $benefit['value'].'%' : \Shared\Money\Money::format((int) $benefit['value'], $benefit['currency']) }}</dd></div>
            @endif
            @if ($benefit['per_member_limit'])
                <div class="ac-row"><dt class="ac-label">Per member</dt><dd>{{ $benefit['per_member_limit'] }}</dd></div>
            @endif
            @if ($benefit['remaining'] !== null)
                <div class="ac-row"><dt class="ac-label">Remaining</dt><dd>{{ $benefit['remaining'] }}</dd></div>
            @endif
            @if ($benefit['ends_at'])
                <div class="ac-row"><dt class="ac-label">Valid until</dt><dd>{{ \Illuminate\Support\Carbon::parse($benefit['ends_at'])->format('j M Y') }}</dd></div>
            @endif
            @if ($benefit['partner']['website'])
                <div class="ac-row"><dt class="ac-label">Partner</dt><dd><a class="ac-link" href="{{ $benefit['partner']['website'] }}" rel="noopener" target="_blank">{{ $benefit['partner']['name'] }}</a></dd></div>
            @endif
        </dl>
        @if ($benefit['terms'])
            <h2 class="ac-h">Terms</h2>
            <p class="ac-note">{!! nl2br(e($benefit['terms'])) !!}</p>
        @endif

        @if ($benefit['eligibility']['eligible'])
            <form method="POST" action="{{ route('benefits.claim', $benefit['slug']) }}">
                @csrf
                <button type="submit" class="ac-btn ac-btn-solid">Claim voucher</button>
            </form>
        @else
            <p class="ac-flash ac-flash-warn">{{ $benefit['eligibility']['message'] }}</p>
        @endif
    </section>
    </div>
</x-account.shell>
