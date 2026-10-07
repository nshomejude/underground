<x-account.shell title="Payments" active="payments">
    <header class="ac-top"><div><p class="ac-eyebrow">Member Account</p><h1>Payments</h1></div></header>
    <div class="ac-narrow">
        @if (session('status'))<p class="ac-flash" role="status">{{ session('status') }}</p>@endif
        @if ($page['data'] === [])
            <div class="ac-panel ac-stack">
                <div class="ac-ph">
                    <x-icon name="credit-card" class="ac-pi" />
                    <h3 class="ac-h3">No payments yet</h3>
                </div>
                <p class="ac-lead">Dues, plan upgrades and project contributions you pay by mobile money appear here.</p>
            </div>
        @else
            <div class="ac-panel ac-stack">
                <ul class="ac-list">
                    @foreach ($page['data'] as $p)
                        <li class="ac-row">
                            <span>
                                <a href="{{ route('payments.status', $p['id']) }}">{{ $p['description'] ?: ucfirst(str_replace('_', ' ', $p['purpose'])) }}</a><br>
                                <small>{{ \Illuminate\Support\Carbon::parse($p['created_at'])->format('j M Y, H:i') }}</small>
                            </span>
                            <b>{{ \Shared\Money\Money::format($p['amount_minor'], $p['currency']) }}</b>
                            <x-status-badge :label="ucfirst($p['status'])" :tone="$p['status'] === 'succeeded' ? 'success' : (in_array($p['status'], ['failed', 'expired'], true) ? 'danger' : 'info')" />
                        </li>
                    @endforeach
                </ul>
                @if ($page['meta']['next_cursor'])
                    <a class="ac-btn ac-fit" href="{{ route('account.payments', ['cursor' => $page['meta']['next_cursor']]) }}">Older payments</a>
                @endif
            </div>
        @endif
        <section class="ac-panel ac-stack" id="donate">
            <div class="ac-ph"><x-icon name="handshake" class="ac-pi" /><h3 class="ac-h3">Support FECAPME</h3></div>
            <p class="ac-lead">Make a one-off donation by mobile money. You approve it on your phone.</p>
            @if ($errors->any())
                <p class="ac-flash ac-flash-warn" role="alert">{{ $errors->first() }}</p>
            @endif
            <form method="POST" action="{{ route('account.payments.donate') }}" class="ac-form">
                @csrf
                <input type="hidden" name="form_token" value="{{ old('form_token', (string) \Illuminate\Support\Str::ulid()) }}">
                <label for="donation-amount">Amount (FCFA)</label>
                <input id="donation-amount" name="amount_minor" type="number" min="100" step="100" required value="{{ old('amount_minor', 5000) }}">
                <label for="donation-msisdn">Mobile money number</label>
                <input id="donation-msisdn" name="msisdn" type="tel" inputmode="tel" autocomplete="tel" placeholder="6XX XX XX XX" required value="{{ old('msisdn') }}">
                <label for="donation-channel">Operator</label>
                <select id="donation-channel" name="channel">
                    <option value="">Detect from my number</option>
                    <option value="mtn_momo" @selected(old('channel') === 'mtn_momo')>MTN Mobile Money</option>
                    <option value="orange_money" @selected(old('channel') === 'orange_money')>Orange Money</option>
                </select>
                <label for="donation-note">Note (optional)</label>
                <input id="donation-note" name="note" type="text" maxlength="200" value="{{ old('note') }}">
                <button type="submit" class="ac-btn">Donate</button>
            </form>
        </section>
    </div>
</x-account.shell>
