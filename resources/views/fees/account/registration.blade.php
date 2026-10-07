<x-account.shell title="Registration fee" active="registration-fee">
    <header class="ac-top">
        <div>
            <p class="ac-eyebrow">Member Area</p>
            <h1>Registration fee</h1>
            <p class="ac-sub">The one-time fee due when your membership is approved. Your membership becomes active once it is paid.</p>
        </div>
    </header>

    @if ($errors->any())
        <p class="ac-flash" role="alert">{{ $errors->first() }}</p>
    @endif

    <div class="ac-stack">
        @forelse ($invoices as $invoice)
            <section class="ac-panel" style="--i:{{ $loop->iteration }}" aria-labelledby="reg-{{ $invoice->id }}">
                <p class="ac-eyebrow">{{ $invoice->number }}</p>
                <h2 id="reg-{{ $invoice->id }}">Registration fee: {{ \Shared\Money\Money::format($invoice->amount_minor, $invoice->currency) }}</h2>
                <p><span class="pl-status pl-status-{{ $invoice->status }}">{{ ucfirst($invoice->status) }}</span> &middot; <a href="{{ route('account.registration-fee.print', $invoice->id) }}" target="_blank" rel="noopener">{{ $invoice->status === 'paid' ? __('documents.invoice.receipt') : __('documents.invoice.invoice') }}: {{ __('documents.invoice.view') }}</a></p>
                @if ($invoice->status === 'issued')
                    <form method="POST" action="{{ route('account.registration-fee.pay', $invoice->id) }}" class="ac-form">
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
            <section class="ac-panel" style="--i:1"><p class="ac-lead">No registration fee is due.</p></section>
        @endforelse
    </div>
</x-account.shell>
