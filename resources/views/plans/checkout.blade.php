<x-account.shell title="Buy {{ $plan->name }}" active="plans">
    <header class="ac-top">
        <div>
            <p class="ac-eyebrow">Plans</p>
            <h1>{{ $plan->name }}</h1>
            <p class="ac-sub">{{ $plan->tagline }}</p>
        </div>
        <a href="{{ route('plans.index') }}" class="ac-btn">All plans</a>
    </header>

    @if ($errors->any())
        <p class="ac-flash" role="alert">{{ $errors->first() }}</p>
    @endif

    <section class="ac-panel" style="--i:0" aria-labelledby="co-h">
        @if ($plan->price_minor !== null && $plan->currency === 'XAF' && in_array($plan->billing_interval, ['year', 'month'], true))
            <h2 id="co-h">{{ number_format((int) $plan->price_minor, 0, '.', ' ') }} XAF {{ $plan->intervalLabel() }}</h2>
            <p class="ac-lead">Your plan changes as soon as the payment is confirmed. Paying again for your current plan extends it by one period.</p>
            <form method="POST" action="{{ route('plans.checkout.store', $plan->id) }}" class="ac-form">
                @csrf
                <label for="msisdn">Mobile money number</label>
                <input id="msisdn" name="msisdn" type="tel" inputmode="tel" autocomplete="tel" placeholder="6XX XX XX XX" required value="{{ old('msisdn') }}">
                <label for="channel">Operator</label>
                <select id="channel" name="channel">
                    <option value="">Detect from my number</option>
                    <option value="mtn_momo">MTN Mobile Money</option>
                    <option value="orange_money">Orange Money</option>
                </select>
                <button type="submit" class="ac-btn">Pay now</button>
            </form>
        @else
            <h2 id="co-h">Not sold online</h2>
            <p class="ac-lead">This plan is agreed with our team. <a class="pl-link" href="{{ route('plans.index') }}">Send a plan request</a> instead.</p>
        @endif
    </section>
</x-account.shell>
