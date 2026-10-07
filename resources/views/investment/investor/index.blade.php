<x-account.shell title="Investment opportunities" active="investments">
    @include('companies.partials.styles')
    <header class="ac-top"><div><p class="ac-eyebrow">FECAPME</p><h1>Investment opportunities</h1></div></header>

    <div class="ac-narrow">
        @if (session('status'))<div class="ac-panel"><p>{{ session('status') }}</p></div>@endif

        @if (! $isInvestor)
            <div class="ac-panel ac-stack">
                <div class="ac-ph"><x-icon name="shield-check" class="ac-pi" /><h3 class="ac-h3">Verified investor status</h3></div>
                @if ($profile)<p>Your application is <b>{{ $profile->status }}</b>.</p>@endif
                <p class="co-muted">Verified investors can express interest and request access to company data rooms. FECAPME reviews every application.</p>
                <form method="POST" action="{{ route('investments.apply') }}">
                    @csrf
                    <div class="co-grid">
                        <label class="co-field">Investor type<select name="kind">@foreach (\Infrastructure\Investment\Models\InvestorProfile::KINDS as $k => $v)<option value="{{ $k }}" @selected($profile?->kind === $k)>{{ $v }}</option>@endforeach</select></label>
                        <label class="co-field">Organisation<input name="organisation" maxlength="160" value="{{ $profile?->organisation }}"></label>
                        <label class="co-field co-wide">About you<textarea name="bio" rows="2" maxlength="2000">{{ $profile?->bio }}</textarea></label>
                    </div>
                    <div class="co-actions"><button class="ac-btn ac-fit" type="submit">{{ $profile ? 'Update application' : 'Apply' }}</button></div>
                </form>
            </div>
        @endif

        @if ($audience)
            <form method="GET" action="{{ route('investments.index') }}" class="ac-panel co-grid">
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search" aria-label="Search">
                <select name="instrument" aria-label="Instrument"><option value="">All instruments</option>@foreach (\Domain\Investment\ValueObjects\Instrument::cases() as $i)<option value="{{ $i->value }}" @selected(($filters['instrument'] ?? '') === $i->value)>{{ $i->label() }}</option>@endforeach</select>
                <select name="stage" aria-label="Stage"><option value="">All stages</option>@foreach (\Application\Investment\Support\OpportunityInput::STAGES as $k => $v)<option value="{{ $k }}" @selected(($filters['stage'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
                <select name="region" aria-label="Region"><option value="">All regions</option>@foreach ((array) config('companies.regions') as $k => $v)<option value="{{ $k }}" @selected(($filters['region'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
                <input name="sector" value="{{ $filters['sector'] ?? '' }}" placeholder="Sector slug" aria-label="Sector">
                <label><input type="checkbox" name="following" value="1" @checked(! empty($filters['following']))> Following</label>
                <button class="ac-btn ac-fit" type="submit">Filter</button>
            </form>

            <div class="ac-panel ac-stack">
                <table class="co-table">
                    <tr><th>Round</th><th>Company</th><th>Amount sought</th><th>Instrument</th><th>Deadline</th></tr>
                    @forelse ($results['data'] as $r)
                        <tr>
                            <td><a href="{{ route('investments.show', $r['id']) }}"><b>{{ $r['title'] }}</b></a><br><span class="co-muted">{{ \Illuminate\Support\Str::limit($r['summary'] ?? '', 120) }}</span></td>
                            <td>{{ $r['company']['name'] }}<br><span class="co-muted">{{ config('companies.regions.'.$r['company']['region']) }} · {{ implode(', ', $r['company']['sectors']) }}</span></td>
                            <td>{{ \Shared\Money\Money::format((int) ($r['amount_sought_minor']), $r['currency']) }}</td>
                            <td>{{ \Domain\Investment\ValueObjects\Instrument::from($r['instrument'])->label() }}</td>
                            <td>{{ $r['deadline'] ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="co-muted">No open rounds match.</td></tr>
                    @endforelse
                </table>
                @if ($results['meta']['next_cursor'])<a href="{{ route('investments.index', array_merge($filters, ['cursor' => $results['meta']['next_cursor']])) }}">Next page</a>@endif
            </div>

            @if ($interests)
                <div class="ac-panel ac-stack">
                    <div class="ac-ph"><x-icon name="message-square" class="ac-pi" /><h3 class="ac-h3">Your interests</h3></div>
                    <ul class="ac-list">@foreach ($interests as $i)<li class="ac-row"><span><a href="{{ route('investments.show', $i['opportunity_id']) }}">{{ $i['opportunity_title'] }}</a> · data room: {{ $i['access'] }}</span></li>@endforeach</ul>
                </div>
            @endif
        @endif
    </div>
</x-account.shell>
