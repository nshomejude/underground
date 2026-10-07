<x-account.shell title="Redeem a voucher" active="partner-redeem">
    <header class="ac-top"><div><p class="ac-eyebrow">Benefit partner</p><h1>Redeem a voucher</h1></div></header>
    <div class="ac-narrow">
        @if (session('status'))<p class="ac-flash ac-flash-ok" role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="ac-flash ac-flash-warn" role="alert">{{ $errors->first() }}</p>@endif
        <section class="ac-panel ac-stack">
            <p class="ac-lead">Enter the code the member shows you. Each voucher can be redeemed once.</p>
            <form method="POST" action="{{ route('partner.vouchers.redeem.store') }}" class="ac-form">
                @csrf
                <label for="code">Voucher code</label>
                <input id="code" name="code" type="text" autocomplete="off" placeholder="FB-XXXX-XXXX" required value="{{ old('code') }}">
                <label for="note">Note (optional)</label>
                <input id="note" name="note" type="text" maxlength="300" value="{{ old('note') }}">
                <button type="submit" class="ac-btn">Redeem</button>
            </form>
        </section>
    </div>
</x-account.shell>
