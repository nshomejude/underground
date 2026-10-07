<x-account.shell title="Investment" active="company">
    @include('companies.partials.styles')
    <header class="ac-top"><div><p class="ac-eyebrow">My Company</p><h1>Seeking investment</h1></div></header>

    <div class="ac-narrow">
        @if (session('status'))<div class="ac-panel"><p>{{ session('status') }}</p></div>@endif
        @error('company')<div class="ac-panel"><p class="co-err">{{ $message }}</p></div>@enderror

        @if (! $hasCompany)
            <div class="ac-panel"><p>Register your company first.</p><a class="ac-btn ac-fit" href="{{ route('account.company.show') }}">My company</a></div>
        @else
            <div class="ac-panel ac-stack">
                <div class="ac-ph"><x-icon name="briefcase" class="ac-pi" /><h3 class="ac-h3">Your funding rounds</h3></div>
                <table class="co-table">
                    <tr><th>Round</th><th>Amount</th><th>Status</th><th>Interests</th><th></th></tr>
                    @forelse ($rounds as $r)
                        <tr>
                            <td><b>{{ $r['title'] }}</b><br><span class="co-muted">{{ \Domain\Investment\ValueObjects\Instrument::from($r['instrument'])->label() }}</span></td>
                            <td>{{ \Shared\Money\Money::format((int) ($r['amount_sought_minor']), $r['currency']) }}</td>
                            <td>{{ ucfirst($r['status']) }}{{ $r['close_reason'] ? ' ('.$r['close_reason'].')' : '' }}{{ $r['is_hidden'] ? ' · hidden by FECAPME' : '' }}</td>
                            <td>{{ $r['interests'] }} @if ($r['pending_requests'])<b>· {{ $r['pending_requests'] }} access request(s)</b>@endif</td>
                            <td><a href="{{ route('account.company.investment.edit', $r['id']) }}">Manage</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="co-muted">No rounds yet.</td></tr>
                    @endforelse
                </table>
            </div>

            <div class="ac-panel ac-stack">
                <div class="ac-ph"><x-icon name="file-text" class="ac-pi" /><h3 class="ac-h3">New funding round</h3></div>
                <p class="co-muted">Saved as a draft. Sector and region come from your company profile. Documents stay private until you grant access.</p>
                <form method="POST" action="{{ route('account.company.investment.store') }}">
                    @csrf
                    @include('investment.partials.round-fields', ['round' => null])
                    <div class="co-actions"><button class="ac-btn ac-fit" type="submit">Save draft</button></div>
                </form>
            </div>
        @endif
    </div>
</x-account.shell>
