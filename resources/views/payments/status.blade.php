<x-account.shell title="Payment" active="payments">
    <header class="ac-top"><div><p class="ac-eyebrow">Payments</p><h1>Payment status</h1></div></header>
    <div class="ac-narrow">
        @php
            $tone = match ($payment['status']) {
                'succeeded' => 'success', 'failed', 'expired' => 'danger', default => 'info',
            };
            $open = in_array($payment['status'], ['pending', 'processing'], true);
        @endphp
        <div class="ac-panel ac-stack" id="payment-status" data-poll-url="{{ route('payments.status.poll', $payment['id']) }}" data-open="{{ $open ? '1' : '0' }}">
            <div class="ac-ph">
                <x-icon name="credit-card" class="ac-pi" />
                <h3 class="ac-h3">{{ number_format($payment['amount_minor'], 0, '.', ' ') }} {{ $payment['currency'] }}</h3>
            </div>

            <ul class="ac-list">
                <li class="ac-row"><span>Reference</span><b class="ac-ref">{{ $payment['id'] }}</b></li>
                <li class="ac-row"><span>For</span><b>{{ $payment['description'] ?: ucfirst(str_replace('_', ' ', $payment['purpose'])) }}</b></li>
                <li class="ac-row"><span>Channel</span><b>{{ ['mtn_momo' => 'MTN Mobile Money', 'orange_money' => 'Orange Money'][$payment['channel']] ?? ucfirst($payment['channel']) }}</b></li>
                @if ($payment['msisdn'])
                    <li class="ac-row"><span>Number</span><b>{{ $payment['msisdn'] }}</b></li>
                @endif
                <li class="ac-row"><span>Status</span><span data-status-badge><x-status-badge :label="ucfirst($payment['status'])" :tone="$tone" /></span></li>
            </ul>

            @if ($open)
                <p class="ac-lead" data-status-hint>
                    @if ($payment['redirect_url'])
                        Continue to your operator's page to approve the payment.
                    @else
                        Approve the payment on your phone (check for the USSD prompt or dial your operator's menu). This page updates by itself.
                    @endif
                </p>
                @if ($payment['redirect_url'])
                    <a href="{{ $payment['redirect_url'] }}" class="ac-btn ac-btn-solid ac-fit" rel="noopener">Continue to payment</a>
                @endif
            @elseif ($payment['status'] === 'succeeded')
                <p class="ac-lead">Payment received. Thank you.</p>
            @else
                <p class="ac-lead">This payment did not go through{{ $payment['failure_reason'] ? ': '.$payment['failure_reason'] : '' }}. You can try again.</p>
            @endif

            <a href="{{ route('account.payments') }}" class="ac-btn ac-fit">All my payments</a>
        </div>
    </div>

    @if ($open)
        <script>
            (() => {
                const box = document.getElementById('payment-status');
                let tries = 0;
                const tick = async () => {
                    tries++;
                    try {
                        const res = await fetch(box.dataset.pollUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        if (res.ok) {
                            const { data } = await res.json();
                            if (!['pending', 'processing'].includes(data.status)) { window.location.reload(); return; }
                        }
                    } catch (e) { /* keep polling */ }
                    if (tries < 120) setTimeout(tick, Math.min(3000 + tries * 500, 15000));
                };
                setTimeout(tick, 3000);
            })();
        </script>
    @endif
</x-account.shell>
