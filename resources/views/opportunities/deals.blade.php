<x-account.shell title="Deal pipeline" active="network">
    <header class="ac-top">
        <div>
            <p class="ac-eyebrow">Member Network</p>
            <h1>Deal pipeline</h1>
            <p class="ac-sub">Track deals with your connections from first contact to won or lost.</p>
        </div>
        <nav class="nw-top-links" aria-label="Network sections">
            <a class="ac-btn" href="{{ route('opportunities.index') }}">Opportunities</a>
        </nav>
    </header>

    @if (session('status'))
        <p class="ac-flash" role="status">{{ session('status') }}</p>
    @endif
    @if (session('network_error'))
        <p class="ac-flash ac-flash-warn" role="alert">{{ session('network_error') }}</p>
    @endif

    <section class="ac-panel" aria-labelledby="stats-h">
        <h2 id="stats-h">My last 90 days</h2>
        <dl class="op-stats">
            <div><dt>Matches shown to me</dt><dd>{{ $stats['matches_shown_to_me'] }}</dd></div>
            <div><dt>Times I was suggested</dt><dd>{{ $stats['times_i_was_suggested'] }}</dd></div>
            <div><dt>Requests sent / received</dt><dd>{{ $stats['requests_sent'] }} / {{ $stats['requests_received'] }}</dd></div>
            <div><dt>Accepted connections</dt><dd>{{ $stats['accepted'] }}</dd></div>
            <div><dt>Opportunities posted</dt><dd>{{ $stats['opportunities_posted'] }}</dd></div>
            <div><dt>Responses received</dt><dd>{{ $stats['responses_received'] }}</dd></div>
            <div><dt>Value won</dt><dd>@forelse ($stats['value_won'] as $cur => $amount){{ number_format($amount) }} {{ $cur }} @empty 0 @endforelse</dd></div>
            <div><dt>My median reply time</dt><dd>{{ $stats['my_response_time']['median_hours'] !== null ? $stats['my_response_time']['median_hours'].' h' : '—' }}</dd></div>
        </dl>
    </section>

    <div class="op-board">
        @foreach ($columns as $stage => $deals)
            <section class="ac-panel" aria-label="{{ ucfirst($stage) }}">
                <h2>{{ ucfirst($stage) }} <span class="op-meta">{{ $deals->count() }}</span></h2>
                @foreach ($deals as $deal)
                    @php($other = $deal->owner_id === $me ? $deal->counterparty : $deal->owner)
                    <article class="op-deal">
                        <p><strong>{{ $deal->title }}</strong></p>
                        <p class="op-meta">with {{ $other?->profile?->display_name ?: $other?->name }}
                            @if ($deal->value_minor !== null) · {{ \Shared\Money\Money::format((int) ($deal->value_minor), $deal->currency) }} @endif</p>
                        @if (! in_array($stage, ['won', 'lost'], true))
                            <form method="POST" action="{{ route('deals.stage', $deal->id) }}" class="op-inline">
                                @csrf
                                <select name="stage" class="ac-input" aria-label="Move to">
                                    @foreach (['contacted', 'negotiating', 'won', 'lost'] as $to)
                                        @if (\Domain\Network\Opportunities\DealStage::from($stage)->canMoveTo(\Domain\Network\Opportunities\DealStage::from($to)))
                                            <option value="{{ $to }}">{{ ucfirst($to) }}</option>
                                        @endif
                                    @endforeach
                                </select>
                                <input type="number" min="0" name="value_minor" class="ac-input" placeholder="Value" aria-label="Value" value="{{ $deal->value_minor }}">
                                <input name="lost_reason" class="ac-input" placeholder="Reason if lost" aria-label="Reason if lost" maxlength="300">
                                <button class="ac-btn">Move</button>
                            </form>
                        @endif
                    </article>
                @endforeach
            </section>
        @endforeach
    </div>

    <section class="ac-panel" aria-labelledby="log-h">
        <h2 id="log-h">Log a deal</h2>
        <form method="POST" action="{{ route('deals.store') }}">
            @csrf
            <div class="ac-field">
                <label class="ac-label" for="d-member">Member (profile handle)</label>
                <input id="d-member" name="member" class="ac-input" value="{{ old('member', request('member')) }}" required>
                @error('member') <p class="ac-err">{{ $message }}</p> @enderror
                @error('counterparty') <p class="ac-err">{{ $message }}</p> @enderror
            </div>
            <div class="ac-field">
                <label class="ac-label" for="d-title">Title</label>
                <input id="d-title" name="title" class="ac-input" value="{{ old('title') }}" maxlength="160" required>
            </div>
            <div class="ac-field">
                <label class="ac-label" for="d-value">Estimated value</label>
                <input id="d-value" type="number" min="0" name="value_minor" class="ac-input" value="{{ old('value_minor') }}">
                <select name="currency" class="ac-input" aria-label="Currency">
                    @foreach ($currencies as $c)
                        <option value="{{ $c }}" @selected(old('currency', config('matchmaking.default_currency')) === $c)>{{ $c }}</option>
                    @endforeach
                </select>
            </div>
            <button class="ac-btn ac-btn-solid">Log deal</button>
        </form>
    </section>
</x-account.shell>
