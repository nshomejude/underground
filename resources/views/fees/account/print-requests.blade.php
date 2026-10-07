<x-account.shell title="Print requests" active="print-requests">
    <header class="ac-top">
        <div>
            <p class="ac-eyebrow">Member Area</p>
            <h1>Printed documents</h1>
            <p class="ac-sub">Order a printed membership certificate, petition certificate or membership card. Collect it at the FECAPME office or have it delivered.</p>
        </div>
    </header>

    @if (session('status'))
        <p class="ac-flash ac-flash-ok" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <p class="ac-flash" role="alert">{{ $errors->first() }}</p>
    @endif

    @if ($options !== null)
        @php($prices = collect($options['options'])->keyBy('code'))
        <section class="ac-panel" style="--i:0" aria-labelledby="pr-new">
            <p class="ac-eyebrow">New request</p>
            <h2 id="pr-new">Request a printed copy</h2>
            <form method="POST" action="{{ route('account.print-requests.store') }}" class="ac-form">
                @csrf
                <label for="pr-document">Document</label>
                <select id="pr-document" name="document" required>
                    @foreach ($options['documents'] as $d)
                        <option value="{{ $d['document'] }}" @selected(old('document', $selected) === $d['document'])>{{ $d['label'] }}</option>
                    @endforeach
                </select>

                @if ($options['petitions'] !== [])
                    <label for="pr-ref">Petition (for a petition certificate)</label>
                    <select id="pr-ref" name="document_ref">
                        <option value="">-</option>
                        @foreach ($options['petitions'] as $p)
                            <option value="{{ $p['id'] }}" @selected(old('document_ref', $selectedRef) === $p['id'])>{{ $p['title'] }}</option>
                        @endforeach
                    </select>
                @endif

                <fieldset>
                    <legend>Printing option</legend>
                    @foreach ($prices as $code => $p)
                        <label><input type="radio" name="fee_code" value="{{ $code }}" required @checked(old('fee_code') === $code)> {{ $p['label'] }}: <b>{{ \Shared\Money\Money::format($p['amount_minor'], $p['currency']) }}</b></label>
                    @endforeach
                    <p class="ac-lead">Certificates: security paper or framed. Membership cards: card printing.</p>
                </fieldset>

                <fieldset>
                    <legend>Hand-over</legend>
                    <label><input type="radio" name="delivery_method" value="pickup" @checked(old('delivery_method', 'pickup') === 'pickup')> Pick up at {{ $options['pickup'] }}</label>
                    <label><input type="radio" name="delivery_method" value="delivery" @checked(old('delivery_method') === 'delivery')> Deliver to me</label>
                </fieldset>
                <label for="pr-address">Delivery address (for delivery)</label>
                <input id="pr-address" name="delivery_address" maxlength="500" value="{{ old('delivery_address') }}">
                <label for="pr-phone">Delivery phone (for delivery)</label>
                <input id="pr-phone" name="delivery_phone" type="tel" maxlength="32" value="{{ old('delivery_phone') }}">

                <label for="pr-msisdn">Mobile money number</label>
                <input id="pr-msisdn" name="msisdn" type="tel" inputmode="tel" autocomplete="tel" placeholder="6XX XX XX XX" required value="{{ old('msisdn') }}">
                <label for="pr-channel">Operator</label>
                <select id="pr-channel" name="channel">
                    <option value="">Detect from my number</option>
                    <option value="mtn_momo">MTN Mobile Money</option>
                    <option value="orange_money">Orange Money</option>
                </select>
                <button type="submit" class="ac-btn">Order and pay</button>
            </form>
        </section>
    @endif

    <div class="ac-stack">
        @forelse ($requests as $r)
            <section class="ac-panel" style="--i:{{ $loop->iteration }}" aria-labelledby="pr-{{ $r->id }}">
                <p class="ac-eyebrow">Request #{{ $r->id }} &middot; {{ $r->created_at?->format('j M Y') }}</p>
                <h2 id="pr-{{ $r->id }}">{{ \Domain\Fees\PrintDocument::from($r->document)->label() }}: {{ \Shared\Money\Money::format($r->amount_minor, $r->currency) }}</h2>
                <p><span class="pl-status pl-status-{{ $r->status }}">{{ ucfirst(str_replace('_', ' ', $r->status)) }}</span></p>
                <p class="ac-lead">{{ $r->delivery_method === 'delivery' ? 'Delivery to '.$r->delivery_address : 'Pick-up at the FECAPME office' }}</p>
                @if ($r->status === 'pending_payment')
                    <form method="POST" action="{{ route('account.print-requests.pay', $r->id) }}" class="ac-form">
                        @csrf
                        <label for="msisdn-{{ $r->id }}">Mobile money number</label>
                        <input id="msisdn-{{ $r->id }}" name="msisdn" type="tel" inputmode="tel" placeholder="6XX XX XX XX" required>
                        <button type="submit" class="ac-btn">Pay {{ \Shared\Money\Money::format($r->amount_minor, $r->currency) }}</button>
                    </form>
                    <form method="POST" action="{{ route('account.print-requests.cancel', $r->id) }}">
                        @csrf
                        <button type="submit" class="ac-btn ac-btn-ghost">Cancel request</button>
                    </form>
                @endif
            </section>
        @empty
            <section class="ac-panel" style="--i:1"><p class="ac-lead">No print requests yet.</p></section>
        @endforelse
    </div>
</x-account.shell>
