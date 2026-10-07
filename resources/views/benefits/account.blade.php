<x-account.shell title="My Vouchers" active="benefits">
    <header class="ac-top">
        <div>
            <p class="ac-eyebrow">Member Benefits</p>
            <h1>My vouchers</h1>
            <p class="ac-sub">Show the code (or the verification link) to the partner to redeem.</p>
        </div>
        <nav aria-label="Benefits sections">
            <a class="ac-btn" href="{{ route('benefits.index') }}">Browse benefits</a>
        </nav>
    </header>

    @if (session('status'))
        <p class="ac-flash ac-flash-ok" role="status">{{ session('status') }}</p>
    @endif

    @if ($vouchers === [])
        <div class="ac-panel">
            <h2 class="ac-h">No vouchers yet</h2>
            <p class="ac-lead">Claim a benefit to receive a voucher code.</p>
        </div>
    @else
        <ul class="ac-stack">
            @foreach ($vouchers as $v)
                <li class="ac-panel">
                    <p class="ac-eyebrow">{{ $v['benefit']['partner'] }} &middot; {{ ucfirst($v['status']) }}</p>
                    <h2 class="ac-h">{{ $v['benefit']['title'] }}</h2>
                    <p class="ac-ref"><strong>{{ $v['code'] }}</strong></p>
                    <p class="ac-hint">
                        Issued {{ \Illuminate\Support\Carbon::parse($v['issued_at'])->format('j M Y') }}
                        @if ($v['expires_at']) &middot; expires {{ \Illuminate\Support\Carbon::parse($v['expires_at'])->format('j M Y') }} @endif
                        @if ($v['redeemed_at']) &middot; redeemed {{ \Illuminate\Support\Carbon::parse($v['redeemed_at'])->format('j M Y') }} @endif
                        &middot; <a class="ac-link" href="{{ $v['verify_url'] }}">Verification link</a>
                    </p>
                </li>
            @endforeach
        </ul>
        @if ($meta['has_more'])
            <p><a class="ac-btn" href="{{ route('account.benefits', ['cursor' => $meta['next_cursor']]) }}">Older vouchers</a></p>
        @endif
    @endif
</x-account.shell>
