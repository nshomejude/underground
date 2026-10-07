<x-account.shell :title="$opportunity->title" active="network">
    <header class="ac-top">
        <div>
            <p class="ac-eyebrow">{{ \Domain\Network\Opportunities\OpportunityType::from($opportunity->type)->label() }} · {{ ucfirst($opportunity->status) }}</p>
            <h1>{{ $opportunity->title }}</h1>
            <p class="ac-sub">
                Posted by {{ $opportunity->owner?->profile?->display_name ?: $opportunity->owner?->name }}
                @if ($opportunity->region) · {{ $opportunity->region }} @endif
                @if ($opportunity->deadline) · deadline {{ $opportunity->deadline->toDateString() }} @endif
            </p>
        </div>
        <nav class="nw-top-links" aria-label="Opportunity sections">
            <a class="ac-btn" href="{{ route('opportunities.index') }}">All opportunities</a>
        </nav>
    </header>

    @if (session('status'))
        <p class="ac-flash" role="status">{{ session('status') }}</p>
    @endif
    @if (session('network_error'))
        <p class="ac-flash ac-flash-warn" role="alert">{{ session('network_error') }}</p>
    @endif

    <section class="ac-panel">
        <p>{!! nl2br(e($opportunity->description)) !!}</p>
        <p class="ac-hint">
            Sectors: {{ collect($opportunity->sectors)->map(fn ($s) => $sectors[$s] ?? $s)->implode(', ') }}
            @if (! empty($opportunity->wanted_roles))
                · Looking for: {{ collect($opportunity->wanted_roles)->map(fn ($r) => $roles[$r] ?? $r)->implode(', ') }}
            @endif
            @if ($opportunity->value_min_minor !== null || $opportunity->value_max_minor !== null)
                · Value: {{ number_format((int) $opportunity->value_min_minor) }} – {{ \Shared\Money\Money::format((int) ((int) $opportunity->value_max_minor), $opportunity->currency) }}
            @endif
        </p>
    </section>

    @if ($is_owner)
        @if ($opportunity->status === 'open')
            <form method="POST" action="{{ route('opportunities.status', $opportunity->id) }}" class="op-inline">
                @csrf
                <button class="ac-btn" name="status" value="closed">Mark as filled</button>
                <button class="ac-btn" name="status" value="withdrawn">Withdraw</button>
            </form>
        @endif

        <section class="ac-panel" aria-labelledby="resp-h">
            <h2 id="resp-h">Responses</h2>
            @forelse ($responses as $r)
                <article class="op-response">
                    <p><strong>{{ $r->responder?->profile?->display_name ?: $r->responder?->name }}</strong> <span class="op-meta">{{ $r->status }} · fit {{ $r->match_score ?? 0 }}</span></p>
                    <p>{{ $r->message }}</p>
                    @if ($r->status === 'pending')
                        <form method="POST" action="{{ route('opportunities.decide', [$opportunity->id, $r->id]) }}" class="op-inline">
                            @csrf
                            <button class="ac-btn ac-btn-solid" name="action" value="accept">Accept and open a deal</button>
                            <button class="ac-btn" name="action" value="decline">Decline</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="ac-hint">No responses yet.</p>
            @endforelse
        </section>

        <section class="ac-panel" aria-labelledby="fit-h">
            <h2 id="fit-h">Companies that fit</h2>
            @forelse ($matches as $m)
                <p>
                    <a class="ac-link" href="{{ route('network.show', $m['profile']->slug) }}">{{ $m['profile']->display_name }}</a>
                    <span class="op-meta">score {{ $m['score'] }} ({{ $m['band'] }})</span><br>
                    <span class="ac-hint">Why: {{ implode(' · ', $m['reasons']) }}</span>
                </p>
            @empty
                <p class="ac-hint">No listed company fits yet.</p>
            @endforelse
        </section>
    @else
        @if ($match && $match['reasons'] !== [])
            <section class="ac-panel">
                <h2>Why this fits you</h2>
                <ul>@foreach ($match['reasons'] as $reason)<li>{{ $reason }}</li>@endforeach</ul>
            </section>
        @endif

        <section class="ac-panel" aria-labelledby="interest-h">
            <h2 id="interest-h">Express interest</h2>
            @if ($my_response)
                <p>You responded on {{ $my_response->created_at?->toDateString() }}. Status: <strong>{{ $my_response->status }}</strong>.</p>
            @elseif ($opportunity->status === 'open')
                <form method="POST" action="{{ route('opportunities.respond', $opportunity->id) }}">
                    @csrf
                    <label class="ac-label" for="r-msg">Message to the poster</label>
                    <textarea id="r-msg" name="message" class="ac-input" rows="4" maxlength="2000" required>{{ old('message') }}</textarea>
                    @error('message') <p class="ac-err">{{ $message }}</p> @enderror
                    <button class="ac-btn ac-btn-solid">Send</button>
                </form>
            @else
                <p class="ac-hint">This opportunity is no longer taking responses.</p>
            @endif
        </section>
    @endif
</x-account.shell>
