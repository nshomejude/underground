<x-account.shell title="My dues" active="dues">
    <header class="ac-top">
        <div>
            <p class="ac-eyebrow">Member Area</p>
            <h1>My dues</h1>
            <p class="ac-sub">Your yearly membership dues. Pay with MTN Mobile Money or Orange Money.</p>
        </div>
    </header>

    @if (session('status'))
        <p class="ac-flash ac-flash-ok" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <p class="ac-flash" role="alert">{{ $errors->first() }}</p>
    @endif

    <section class="ac-panel" style="--i:0" aria-labelledby="dues-standing">
        <p class="ac-eyebrow">Standing</p>
        <h2 id="dues-standing">{{ $inGoodStanding ? 'In good standing' : 'Not in good standing' }}</h2>
        @unless ($inGoodStanding)
            <p class="ac-lead">Unpaid dues past their grace period, or a membership that is not yet approved, suspend voting, petitions and benefits.</p>
        @endunless
    </section>

    <div class="ac-stack">
        @forelse ($invoices as $invoice)
            @php($status = $invoice->displayStatus())
            <section class="ac-panel" style="--i:{{ $loop->iteration }}" aria-labelledby="inv-{{ $invoice->id }}">
                <p class="ac-eyebrow">{{ $invoice->number }}</p>
                <h2 id="inv-{{ $invoice->id }}">{{ $invoice->year }} dues: {{ \Shared\Money\Money::format($invoice->amount_minor, $invoice->currency) }}</h2>
                <p><span class="pl-status pl-status-{{ $status }}">{{ ucfirst($status) }}</span> &middot; <a href="{{ route('account.dues.print', $invoice->id) }}" target="_blank" rel="noopener">{{ $invoice->status === 'paid' ? __('documents.invoice.receipt') : __('documents.invoice.invoice') }}: {{ __('documents.invoice.view') }}</a></p>
                <p class="ac-lead">
                    Due {{ $invoice->due_date->format('j M Y') }}
                    @if ($status === 'overdue') &middot; grace until {{ $invoice->grace_until->format('j M Y') }} @endif
                    @if ($invoice->paid_at) &middot; paid {{ $invoice->paid_at->format('j M Y') }} @endif
                </p>
                @if ($invoice->status === 'issued')
                    <form method="POST" action="{{ route('account.dues.pay', $invoice->id) }}" class="ac-form">
                        @csrf
                        <label for="msisdn-{{ $invoice->id }}">Mobile money number</label>
                        <input id="msisdn-{{ $invoice->id }}" name="msisdn" type="tel" inputmode="tel" autocomplete="tel" placeholder="6XX XX XX XX" required value="{{ old('msisdn') }}">
                        <label for="channel-{{ $invoice->id }}">Operator</label>
                        <select id="channel-{{ $invoice->id }}" name="channel">
                            <option value="">Detect from my number</option>
                            <option value="mtn_momo">MTN Mobile Money</option>
                            <option value="orange_money">Orange Money</option>
                        </select>
                        <button type="submit" class="ac-btn">Pay {{ \Shared\Money\Money::format($invoice->amount_minor, $invoice->currency) }}</button>
                    </form>
                @endif
            </section>
        @empty
            <section class="ac-panel" style="--i:1"><p class="ac-lead">No dues invoices yet.</p></section>
        @endforelse
    </div>
</x-account.shell>
