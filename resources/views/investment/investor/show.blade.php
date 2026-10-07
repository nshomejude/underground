<x-account.shell :title="$round['title']" active="investments">
    @include('companies.partials.styles')
    @php($fmt = fn ($v) => $v === null ? '-' : number_format((int) $v, 0, '.', ' '))
    <header class="ac-top"><div><p class="ac-eyebrow"><a href="{{ route('investments.index') }}">Investment opportunities</a></p><h1>{{ $round['title'] }}</h1></div></header>

    <div class="ac-narrow">
        @if (session('status'))<div class="ac-panel"><p>{{ session('status') }}</p></div>@endif
        @foreach (['company', 'status'] as $key)@error($key)<div class="ac-panel"><p class="co-err">{{ $message }}</p></div>@enderror @endforeach

        <div class="ac-panel ac-stack">
            <p><b>{{ $round['company']['name'] }}</b> · {{ config('companies.regions.'.$round['company']['region']) }} · {{ implode(', ', $round['company']['sectors']) }}</p>
            <p>{{ $round['summary'] }}</p>
            <ul class="ac-list">
                <li class="ac-row"><span><b>Amount sought</b><br>{{ $fmt($round['amount_sought_minor']) }} {{ $round['currency'] }}</span></li>
                <li class="ac-row"><span><b>Minimum ticket</b><br>{{ $fmt($round['min_ticket_minor']) }}</span></li>
                <li class="ac-row"><span><b>Instrument</b><br>{{ \Domain\Investment\ValueObjects\Instrument::from($round['instrument'])->label() }}</span></li>
                <li class="ac-row"><span><b>Stage</b><br>{{ \Application\Investment\Support\OpportunityInput::STAGES[$round['stage']] ?? '-' }}</span></li>
                <li class="ac-row"><span><b>Deadline</b><br>{{ $round['deadline'] ?? '-' }}</span></li>
                <li class="ac-row"><span><b>Status</b><br>{{ ucfirst($round['status']) }}</span></li>
            </ul>
            <form method="POST" action="{{ route('investments.follow', $round['id']) }}">@csrf
                @if ($round['following'])<input type="hidden" name="unfollow" value="1">@endif
                <button class="ac-btn ac-fit" type="submit">{{ $round['following'] ? 'Unfollow' : 'Follow' }}</button>
            </form>
        </div>

        @if ($round['use_of_funds'])
            <div class="ac-panel ac-stack"><h3 class="ac-h3">Use of funds</h3>
                <table class="co-table">@foreach ($round['use_of_funds'] as $u)<tr><td>{{ $u['label'] }}</td><td>{{ $fmt($u['amount_minor']) }}</td></tr>@endforeach</table>
            </div>
        @endif

        <div class="ac-panel ac-stack"><h3 class="ac-h3">Traction and achievements</h3>
            @php($t = $round['traction'])
            <p>Revenue band: {{ \Application\Investment\Support\OpportunityInput::REVENUE_BANDS[$t['revenue_band'] ?? ''] ?? '-' }} · Employees: {{ $t['employees'] ?? '-' }}</p>
            @if (! empty($t['customers']))<p>Customers: {{ $t['customers'] }}</p>@endif
            @if (! empty($t['milestones']))<ul>@foreach ($t['milestones'] as $m)<li>{{ $m['date'] }}: {{ $m['title'] }}</li>@endforeach</ul>@endif
            @if (! empty($t['certifications']))<p>Certifications: {{ implode(', ', $t['certifications']) }}</p>@endif
            @if (! empty($t['awards']))<p>Awards: {{ implode(', ', $t['awards']) }}</p>@endif
            @if (! empty($t['past_funding']))<p>Past funding:</p><ul>@foreach ($t['past_funding'] as $p)<li>{{ $p['date'] }} · {{ $p['source'] }} · {{ $fmt($p['amount_minor']) }}</li>@endforeach</ul>@endif
            @if ($round['assets'])<p>Assets and resources: {{ $round['assets'] }}</p>@endif
            @if ($round['team'])<p>Team: @foreach ($round['team'] as $m){{ $m['name'] }} ({{ $m['role'] }})@if (! $loop->last), @endif @endforeach</p>@endif
        </div>

        @if ($round['financials'])
            <div class="ac-panel ac-stack"><h3 class="ac-h3">Shared annual figures</h3>
                <table class="co-table"><tr><th>Year</th><th>Revenue</th><th>Profit before tax</th><th>Employees</th></tr>
                    @foreach ($round['financials'] as $f)<tr><td>{{ $f['fiscal_year'] }}</td><td>{{ $fmt($f['revenue_minor']) }} {{ $f['currency'] }}</td><td>{{ $fmt($f['net_profit_minor']) }}</td><td>{{ $f['employees'] ?? '-' }}</td></tr>@endforeach
                </table>
            </div>
        @endif

        <div class="ac-panel ac-stack"><h3 class="ac-h3">Data room</h3>
            @if (isset($round['documents']['count']))
                <p class="co-muted">{{ $round['documents']['count'] }} private document(s). Request access to open them; the company decides and every download is logged.</p>
            @else
                <ul class="ac-list">@foreach ($round['documents'] as $d)<li class="ac-row"><a href="{{ route('investments.documents.show', [$round['id'], $d['id']]) }}">{{ $d['name'] }}</a></li>@endforeach</ul>
            @endif
        </div>

        @if ($round['viewer']['is_investor'] && $round['status'] === 'published' && ! $round['viewer']['can_manage'])
            <div class="ac-panel ac-stack"><h3 class="ac-h3">Express interest</h3>
                @if ($round['your_interest'])<p>You expressed interest. Data room: <b>{{ $round['your_interest']['access'] }}</b>.</p>@endif
                <form method="POST" action="{{ route('investments.interest', $round['id']) }}">@csrf
                    <div class="co-grid">
                        <label class="co-field">Indicative ticket (XAF)<input name="ticket_minor" type="number" min="0" value="{{ $round['your_interest']['ticket_minor'] ?? '' }}"></label>
                        <label class="co-field co-wide">Message<textarea name="message" rows="2" maxlength="2000">{{ $round['your_interest']['message'] ?? '' }}</textarea></label>
                        <label><input type="checkbox" name="request_documents" value="1"> Request access to the data room</label>
                    </div>
                    <div class="co-actions"><button class="ac-btn ac-fit" type="submit">Send</button></div>
                </form>
            </div>
        @endif
    </div>
</x-account.shell>
