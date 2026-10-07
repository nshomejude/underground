<x-admin.shell title="Payment" max-width="max-w-4xl">
    @if (session('status'))
        <p class="mb-4 rounded-adm border border-gold/40 bg-gold/10 p-3 text-sm text-cream" role="status">{{ session('status') }}</p>
    @endif

    <div class="flex flex-col gap-6 rounded-adm border border-hairline bg-surface px-5 py-6 shadow-adm-xs sm:px-8 sm:py-8">
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-[13px] text-body">Reference</dt><dd class="font-mono text-cream">{{ $payment['id'] }}</dd></div>
            <div><dt class="text-[13px] text-body">Status</dt><dd class="text-cream">{{ ucfirst($payment['status']) }}{{ $payment['failure_reason'] ? ' ('.$payment['failure_reason'].')' : '' }}</dd></div>
            <div><dt class="text-[13px] text-body">Amount</dt><dd class="text-cream">{{ \Shared\Money\Money::format((int) ($payment['amount_minor']), $payment['currency']) }}</dd></div>
            <div><dt class="text-[13px] text-body">Purpose</dt><dd class="text-cream">{{ $payment['purpose'] }} &middot; {{ $payment['payable_type'] }} #{{ $payment['payable_id'] }}</dd></div>
            <div><dt class="text-[13px] text-body">Member</dt><dd class="text-cream">{{ $payment['member_id'] ?? 'Guest' }}</dd></div>
            <div><dt class="text-[13px] text-body">Channel / provider</dt><dd class="text-cream">{{ $payment['channel'] }} / {{ $payment['provider'] }}</dd></div>
            <div><dt class="text-[13px] text-body">Number</dt><dd class="text-cream">{{ $payment['msisdn'] ?? 'n/a' }}</dd></div>
            <div><dt class="text-[13px] text-body">Provider transaction</dt><dd class="text-cream">{{ $payment['provider_transaction_id'] ?? 'n/a' }}</dd></div>
            @if ($payment['refunded_amount_minor'])
                <div><dt class="text-[13px] text-body">Refunded</dt><dd class="text-cream">{{ \Shared\Money\Money::format((int) ($payment['refunded_amount_minor']), $payment['currency']) }}</dd></div>
            @endif
            @if ($manual?->manual_reason)
                <div class="sm:col-span-2"><dt class="text-[13px] text-body">Manual payment</dt><dd class="text-cream">{{ $manual->manual_reason }}
                    @if ($manual->attachment_path)
                        &middot; <a class="text-gold underline" href="{{ route('admin.payments.attachment', $payment['id']) }}">Evidence</a>
                    @endif
                </dd></div>
            @endif
        </dl>

        <section>
            <h2 class="mb-2 text-sm font-semibold text-cream">Status history</h2>
            <ul class="text-sm text-body">
                @foreach ($history as $h)
                    <li>{{ $h->created_at }}: {{ $h->from_status ?? 'new' }} &rarr; {{ $h->to_status }}{{ $h->reason ? ' ('.$h->reason.')' : '' }}{{ $h->actor_id ? ' by #'.$h->actor_id : '' }}</li>
                @endforeach
            </ul>
        </section>

        <section>
            <h2 class="mb-2 text-sm font-semibold text-cream">Provider calls ({{ count($attempts) }}) and callbacks ({{ count($receipts) }})</h2>
            <ul class="text-xs text-body">
                @foreach ($attempts as $a)
                    <li>{{ $a->created_at }} {{ $a->operation }}: {{ $a->success ? 'ok' : 'error' }} {{ $a->error }}</li>
                @endforeach
                @foreach ($receipts as $r)
                    <li>{{ $r->created_at }} callback {{ $r->event_id }}: {{ $r->signature_valid ? 'authenticated' : 'rejected' }}{{ $r->processed_at ? ', processed' : '' }}</li>
                @endforeach
            </ul>
        </section>

        @if ($payment['status'] === 'succeeded')
            <form method="POST" action="{{ route('admin.payments.refund', $payment['id']) }}" class="flex flex-col gap-4">
                @csrf
                <h2 class="text-sm font-semibold text-cream">Record a refund</h2>
                <x-admin.field name="amount_minor" label="Amount refunded" type="number" :value="$payment['amount_minor']" />
                <x-admin.textarea-field name="reason" label="Reason" rows="2" />
                <div><x-button variant="secondary" type="submit">Record refund</x-button></div>
            </form>
        @endif

        <a href="{{ route('admin.payments.index') }}" class="text-xs font-semibold uppercase tracking-wider text-muted hover:text-cream">Back to payments</a>
    </div>
</x-admin.shell>
