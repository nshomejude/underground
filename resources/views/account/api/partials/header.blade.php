@php
    $active = $active ?? 'keys';
    $issued = $issued ?? null;
@endphp
<header class="ac-top">
    <div>
        <p class="ac-eyebrow">Member Account</p>
        <h1>API &amp; Webhooks</h1>
        <p class="ac-sub">Connect your own systems to the network. Keys, usage and event delivery.</p>
    </div>
    <a class="ac-btn" href="{{ route('developers') }}">Developer docs <x-icon name="arrow-right" class="h-4 w-4" /></a>
</header>

<nav class="ap-tabs" aria-label="API sections">
    <a class="ap-tab" href="{{ route('account.api') }}" @if ($active === 'keys') aria-current="page" @endif>API keys</a>
    <a class="ap-tab" href="{{ route('account.api.usage') }}" @if ($active === 'usage') aria-current="page" @endif>Usage</a>
    <a class="ap-tab" href="{{ route('account.api.webhooks') }}" @if ($active === 'webhooks') aria-current="page" @endif>Webhooks</a>
</nav>

@if (session('status'))
    <p class="ac-flash ac-flash-ok" role="status">{{ session('status') }}</p>
@endif

@if ($issued)
    <section class="ap-secret" role="alert" aria-labelledby="ap-issued">
        <h2 id="ap-issued" class="ac-h3">{{ $issued['title'] }}</h2>
        <p>{{ $issued['kind'] === 'key' ? 'Copy this key now. For your security it is shown only once and we store only a hash of it.' : 'Copy this signing secret now. It is shown only once; use it to verify the signature on each delivery.' }}</p>
        <code id="ap-secret-value">{{ $issued['secret'] }}</code>
        <div class="ap-actions">
            <button type="button" class="ac-btn ac-btn-solid" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('ap-secret-value').textContent.trim()); this.textContent='Copied';">
                <x-icon name="copy" class="h-4 w-4" /> Copy
            </button>
        </div>
    </section>
@endif
