@php
    $status = $proposal->statusEnum();
    $reviewable = in_array($status->value, ['submitted', 'under_review'], true);
@endphp

<x-admin.shell :title="'Proposal: '.$proposal->title">
    <div class="vt">
        <a class="vt-back" href="{{ route('admin.proposals.index') }}"><x-icon name="arrow-left" />Review queue</a>

        @if (session('status'))
            <div class="vt-alert" role="status"><x-icon name="check-circle" /><span>{{ session('status') }}</span></div>
        @endif
        @if ($errors->any())
            <div class="vt-alert vt-alert-error" role="alert"><x-icon name="triangle-alert" /><span>{{ $errors->first() }}</span></div>
        @endif

        <section class="vt-panel">
            <div class="vt-chips">
                <span class="vt-chip vt-chip-gold">{{ ucfirst($proposal->category) }}</span>
                <span class="vt-chip">{{ $status->label() }}</span>
                @if ($proposal->sector)<span class="vt-chip">{{ $proposal->sector }}</span>@endif
            </div>
            <h2>{{ $proposal->title }}</h2>
            <p class="vt-hint">By {{ $proposal->author?->name }} · {{ $proposal->supporters_count }} of {{ $threshold }} supporters</p>
            @if ($proposal->motion)
                <p><a class="vt-btn" href="{{ route('admin.motions.show', $proposal->motion_id) }}">Motion #{{ $proposal->motion_id }}: {{ $proposal->motion->title }}</a></p>
            @endif
            <h3>Problem</h3>
            <p style="white-space: pre-line">{{ $proposal->problem }}</p>
            <h3>Proposed change</h3>
            <p style="white-space: pre-line">{{ $proposal->proposed_change }}</p>
            @if ($proposal->rationale)
                <h3>Rationale</h3>
                <p style="white-space: pre-line">{{ $proposal->rationale }}</p>
            @endif
            @foreach ((array) $proposal->attachments as $a)
                <p><a href="{{ $a['url'] }}" rel="noopener noreferrer nofollow" target="_blank">{{ $a['name'] }}</a></p>
            @endforeach
        </section>

        @if ($reviewable)
            <form method="POST" action="{{ route('admin.proposals.review', $proposal->id) }}" class="vt-panel">
                @csrf
                <h2>Decision</h2>
                <div class="vt-field">
                    <label class="vt-label" for="rv-decision">Decision</label>
                    <select class="vt-select" id="rv-decision" name="decision" required>
                        @if ($status->value === 'submitted')<option value="start_review">Start review now</option>@endif
                        <option value="accept">Accept for vote</option>
                        <option value="needs_changes">Send back for changes</option>
                        <option value="reject">Reject</option>
                    </select>
                </div>
                <div class="vt-field">
                    <label class="vt-label" for="rv-reason">Reason for the member <span class="vt-hint">(required to reject or send back)</span></label>
                    <textarea class="vt-textarea" id="rv-reason" name="reason" rows="3" maxlength="2000">{{ old('reason') }}</textarea>
                    @error('reason')<p class="vt-err">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="vt-btn vt-btn-solid">Record decision</button>
            </form>
        @endif

        @if ($status->value === 'accepted_for_vote')
            <form method="POST" action="{{ route('admin.proposals.promote', $proposal->id) }}" class="vt-panel">
                @csrf
                <h2>Put to the vote</h2>
                <p class="vt-hint">Creates a decision motion from this proposal through the standard motion process.</p>
                <div class="vt-row">
                    <div class="vt-field">
                        <label class="vt-label" for="pm-closes">Voting closes</label>
                        <input class="vt-input" id="pm-closes" name="closes_at" type="datetime-local" required value="{{ old('closes_at', now()->addDays((int) ($motionDefaults['voting_days'] ?? 14))->format('Y-m-d\TH:i')) }}">
                        @error('closes_at')<p class="vt-err">{{ $message }}</p>@enderror
                    </div>
                    <div class="vt-field">
                        <label class="vt-label" for="pm-quorum">Quorum</label>
                        <input class="vt-input" id="pm-quorum" name="quorum" type="number" min="1" required value="{{ old('quorum', $motionDefaults['quorum'] ?? 10) }}">
                    </div>
                    <div class="vt-field">
                        <label class="vt-label" for="pm-tier">Minimum tier rank</label>
                        <input class="vt-input" id="pm-tier" name="min_tier_rank" type="number" min="1" max="3" required value="{{ old('min_tier_rank', $motionDefaults['min_tier_rank'] ?? 1) }}">
                    </div>
                    <div class="vt-field">
                        <label class="vt-label" for="pm-pass">Pass threshold %</label>
                        <input class="vt-input" id="pm-pass" name="pass_threshold" type="number" min="50" max="100" value="{{ old('pass_threshold', $motionDefaults['pass_threshold'] ?? 50) }}">
                    </div>
                </div>
                <label class="vt-check"><input type="checkbox" name="publish" value="1"> Publish the motion immediately</label>
                <button type="submit" class="vt-btn vt-btn-solid">Create motion</button>
            </form>
        @endif

        <section class="vt-panel" id="comments">
            <h2>Discussion ({{ $comments->count() }})</h2>
            @forelse ($comments as $c)
                <article style="border-top: 1px solid var(--line, #ddd); padding: 8px 0; @if ($c->parent_id) margin-left: 32px; @endif">
                    <p class="vt-hint">#{{ $c->id }} {{ $c->user?->name }} · {{ $c->created_at?->diffForHumans() }} · {{ $c->reports_count }} reports @if ($c->hidden_at) · <strong>hidden</strong>: {{ $c->hidden_reason }} @endif</p>
                    <p style="white-space: pre-line">{{ $c->body }}</p>
                    <form method="POST" action="{{ route('admin.proposals.comments.moderate', [$proposal->id, $c->id]) }}" class="vt-row">
                        @csrf
                        @if ($c->hidden_at)
                            <input type="hidden" name="action" value="restore">
                            <button class="vt-btn" type="submit">Restore</button>
                        @else
                            <input type="hidden" name="action" value="hide">
                            <label class="vt-sr" for="hide-{{ $c->id }}">Reason</label>
                            <input class="vt-input" id="hide-{{ $c->id }}" name="reason" maxlength="300" placeholder="Reason for hiding" required>
                            <button class="vt-btn" type="submit">Hide</button>
                        @endif
                    </form>
                </article>
            @empty
                <p class="vt-hint">No comments.</p>
            @endforelse
        </section>

        <section class="vt-panel">
            <h2>Supporters ({{ $supporters->count() }})</h2>
            <p>{{ $supporters->map(fn ($s) => $s->user?->name)->filter()->implode(', ') ?: 'None yet.' }}</p>
        </section>

        <section class="vt-panel">
            <h2>History</h2>
            <ul>
                @foreach ($history as $h)
                    <li>{{ $h->created_at?->format('j M Y H:i') }} · {{ $h->action }} · {{ $h->actor?->name ?? 'system' }} @if ($h->note) · {{ $h->note }} @endif</li>
                @endforeach
            </ul>
        </section>
    </div>
</x-admin.shell>
