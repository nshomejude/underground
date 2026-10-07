<x-admin.shell title="Fees">
    @if (session('status'))
        <p class="mb-4 rounded-adm border border-gold/40 px-4 py-3 text-sm text-cream" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <p class="mb-4 rounded-adm border border-red-500/40 px-4 py-3 text-sm text-cream" role="alert">{{ $errors->first() }}</p>
    @endif

    @php($input = 'block rounded-adm border border-hairline bg-surface px-2 py-1.5 text-sm text-cream')

    <p class="mb-4 text-sm text-body">
        FECAPME charges two membership fees per tier: a one-time <b>registration fee</b> (invoiced when the application is approved; the member is not in good standing until it is paid)
        and the yearly <b>membership fee</b> (the dues schedule for the year). Amounts are whole FCFA. A tier showing 0 is <b>not configured</b>.
        <a href="{{ route('admin.print-requests.index') }}" class="text-gold">Print requests &rarr;</a>
    </p>

    <form method="GET" action="{{ route('admin.fees.index') }}" class="mb-4 flex items-end gap-2">
        <label class="text-xs text-muted">Membership fee year <input name="year" type="number" value="{{ $year }}" class="{{ $input }} w-24"></label>
        <button class="rounded-adm border border-hairline px-3 py-1.5 text-xs font-semibold uppercase tracking-wider text-body">Show</button>
    </form>

    <h2 class="mb-2 text-sm font-semibold uppercase tracking-wider text-muted">Membership fees per tier</h2>
    <div class="mb-8 overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
        <table class="w-full min-w-[760px] border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-hairline bg-surface-raised/40 text-[11px] font-medium uppercase tracking-wider text-muted">
                    <th class="px-4 py-3 font-semibold">Tier</th>
                    <th class="px-4 py-3 font-semibold">Registration fee (one-time)</th>
                    <th class="px-4 py-3 font-semibold">Membership fee {{ $year }} (dues)</th>
                    <th class="px-4 py-3 font-semibold"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tiers as $t)
                    <tr class="border-b border-hairline last:border-b-0">
                        <td class="px-4 py-3 text-cream">
                            {{ $t['name'] }}
                            @unless ($t['configured'])<span class="ml-2 rounded-adm border border-red-500/40 px-1.5 text-[10px] uppercase text-cream">Not configured</span>@endunless
                        </td>
                        <td class="px-4 py-3 text-body" colspan="3">
                            <form method="POST" action="{{ route('admin.fees.tiers.update', $t['tier']) }}" class="flex flex-wrap items-end gap-3">
                                @csrf
                                <input type="hidden" name="year" value="{{ $year }}">
                                <label class="text-xs text-muted">Registration (FCFA)
                                    <input name="registration_fee_minor" type="number" min="0" step="1" value="{{ $t['registration_fee_minor'] }}" class="{{ $input }} w-36">
                                </label>
                                <span class="text-xs text-muted">{{ \Shared\Money\Money::format($t['registration_fee_minor']) }}</span>
                                <label class="text-xs text-muted">Membership (FCFA)
                                    <input name="membership_fee_minor" type="number" min="0" step="1" value="{{ $t['membership_fee_minor'] }}" class="{{ $input }} w-36">
                                </label>
                                <span class="text-xs text-muted">{{ \Shared\Money\Money::format($t['membership_fee_minor']) }}</span>
                                <button class="text-xs font-semibold uppercase tracking-wider text-gold">Save</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-muted">No membership tiers.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="mb-2 text-sm font-semibold uppercase tracking-wider text-muted">Printing services (shown to members only when they order a print)</h2>
    <div class="mb-8 overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
        <table class="w-full min-w-[640px] border-collapse text-left text-sm">
            <tbody>
                @foreach ($printing as $p)
                    <tr class="border-b border-hairline last:border-b-0">
                        <td class="px-4 py-3 text-cream">{{ $p['label'] }} <span class="text-xs text-muted">({{ $p['code'] }})</span></td>
                        <td class="px-4 py-3">
                            <form method="POST" action="{{ route('admin.fees.prices.update', $p['code']) }}" class="flex items-end gap-3">
                                @csrf
                                <input name="amount_minor" type="number" min="1" step="1" value="{{ $p['amount_minor'] }}" aria-label="Price in FCFA" class="{{ $input }} w-36">
                                <span class="text-xs text-muted">{{ \Shared\Money\Money::format($p['amount_minor'], $p['currency']) }}</span>
                                <button class="text-xs font-semibold uppercase tracking-wider text-gold">Save</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <h2 class="mb-2 text-sm font-semibold uppercase tracking-wider text-muted">Registration invoices</h2>
    <div class="overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
        <table class="w-full min-w-[760px] border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-hairline bg-surface-raised/40 text-[11px] font-medium uppercase tracking-wider text-muted">
                    <th class="px-4 py-3 font-semibold">Number</th>
                    <th class="px-4 py-3 font-semibold">Member</th>
                    <th class="px-4 py-3 font-semibold">Amount</th>
                    <th class="px-4 py-3 font-semibold">Status</th>
                    <th class="px-4 py-3 font-semibold">Waive</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($invoices as $i)
                    <tr class="border-b border-hairline last:border-b-0">
                        <td class="px-4 py-3 text-cream">{{ $i->number }}</td>
                        <td class="px-4 py-3 text-body">{{ $i->email }} &middot; {{ $i->tier_slug }}</td>
                        <td class="px-4 py-3 text-body">{{ \Shared\Money\Money::format($i->amount_minor, $i->currency) }}</td>
                        <td class="px-4 py-3 text-body">{{ $i->status }}</td>
                        <td class="px-4 py-3">
                            @if ($i->status === 'issued')
                                <form method="POST" action="{{ route('admin.fees.registration.waive', $i->id) }}" class="flex gap-2">
                                    @csrf
                                    <input name="reason" required minlength="5" placeholder="Reason" class="{{ $input }} w-48">
                                    <button class="text-xs font-semibold uppercase tracking-wider text-gold">Waive</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-muted">No registration invoices yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-admin.shell>
