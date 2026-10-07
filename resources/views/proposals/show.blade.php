@php
    $p = $proposal;
    $v = $p['viewer'];
    $pct = min(100, (int) round($p['supporters_count'] / max(1, $p['support_threshold']) * 100));
@endphp

<x-account.shell :title="$p['title']" active="proposals">
    <div class="vt">
        <a class="vt-back" href="{{ route('proposals.index') }}"><x-icon name="arrow-left" />All proposals</a>

        @if (session('status'))
            <div class="vt-alert" role="status"><x-icon name="check-circle" /><span>{{ session('status') }}</span></div>
        @endif
        @if ($errors->any())
            <div class="vt-alert vt-alert-error" role="alert"><x-icon name="triangle-alert" /><span>{{ $errors->first() }}</span></div>
        @endif

        <header class="vt-head">
            <div>
                <div class="vt-chips">
                    <span class="vt-chip vt-chip-gold">{{ ucfirst($p['category']) }}</span>
                    <span class="vt-chip">{{ $p['status_label'] }}</span>
                    @if ($p['sector'])<span class="vt-chip">{{ $p['sector'] }}</span>@endif
                </div>
                <h1>{{ $p['title'] }}</h1>
                <p class="vt-lead">Proposed by {{ $p['author']['name'] }}</p>
            </div>
        </header>

        <section class="vt-panel" aria-label="Support">
            <div class="vt-meter">
                <div class="vt-meter-bar"><div class="vt-meter-fill" style="width: {{ $pct }}%"></div></div>
                <p class="vt-meter-text">{{ $p['supporters_count'] }} of {{ $p['support_threshold'] }} co-signatures needed for review</p>
            </div>
            <div class="vt-actions">
                @if ($v['can_support'])
                    <form method="POST" action="{{ route('proposals.support', $p['id']) }}">@csrf<button class="vt-btn vt-btn-solid" type="submit"><x-icon name="check" />Co-sign</button></form>
                @endif
                @if ($v['can_withdraw_support'])
                    <form method="POST" action="{{ route('proposals.support.destroy', $p['id']) }}">@csrf @method('DELETE')<button class="vt-btn" type="submit">Withdraw co-signature</button></form>
                @elseif ($v['supported'])
                    <span class="vt-hint">You co-signed this proposal.</span>
                @endif
                @if ($v['can_edit'])
                    <a class="vt-btn" href="{{ route('proposals.edit', $p['id']) }}">Edit</a>
                @endif
                @if ($v['can_submit'])
                    <form method="POST" action="{{ route('proposals.submit', $p['id']) }}">@csrf<button class="vt-btn vt-btn-solid" type="submit">Submit to the membership</button></form>
                @endif
                @if ($p['motion_id'])
                    <a class="vt-btn vt-btn-solid" href="{{ route('votes.show', $p['motion_id']) }}">Go to the vote</a>
                @endif
            </div>
            @if ($p['review'] && $p['review']['note'])
                <p class="vt-hint">Secretariat note: {{ $p['review']['note'] }}</p>
            @endif
        </section>

        <section class="vt-panel vt-prose">
            <h2>The problem</h2>
            <p style="white-space: pre-line">{{ $p['problem'] }}</p>
            <h2>The proposed change</h2>
            <p style="white-space: pre-line">{{ $p['proposed_change'] }}</p>
            @if ($p['rationale'])
                <h2>Rationale</h2>
                <p style="white-space: pre-line">{{ $p['rationale'] }}</p>
            @endif
            @if ($p['attachments'])
                <h2>Supporting documents</h2>
                <ul>
                    @foreach ($p['attachments'] as $a)
                        <li><a href="{{ $a['url'] }}" rel="noopener noreferrer nofollow" target="_blank">{{ $a['name'] }}</a></li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="vt-section" id="discussion" aria-labelledby="pr-discussion">
            <h2 id="pr-discussion">Discussion <span class="vt-count">{{ count($threads) }}</span></h2>

            @forelse ($threads as $t)
                @foreach (array_merge([$t], $t['replies']) as $c)
                    <article class="vt-panel" @if ($c['parent_id']) style="margin-left: 32px" @endif>
                        <p class="vt-hint">{{ $c['author']['name'] }} · {{ \Illuminate\Support\Carbon::parse($c['created_at'])->diffForHumans() }}</p>
                        @if ($c['hidden'])
                            <p class="vt-hint"><em>This comment was hidden by a moderator.</em></p>
                        @else
                            <p style="white-space: pre-line">{{ $c['body'] }}</p>
                            @if (! $c['mine'])
                                <details>
                                    <summary class="vt-hint">Report</summary>
                                    <form method="POST" action="{{ route('proposals.comments.report', [$p['id'], $c['id']]) }}">
                                        @csrf
                                        <label class="vt-label" for="rep-{{ $c['id'] }}">Why should moderators look at this?</label>
                                        <input class="vt-input" id="rep-{{ $c['id'] }}" name="reason" maxlength="500">
                                        <button class="vt-btn" type="submit">Send report</button>
                                    </form>
                                </details>
                            @endif
                        @endif
                    </article>
                @endforeach
                @if ($v['can_comment'])
                    <form method="POST" action="{{ route('proposals.comments.store', $p['id']) }}" style="margin-left: 32px">
                        @csrf
                        <input type="hidden" name="parent_id" value="{{ $t['id'] }}">
                        <label class="vt-sr" for="reply-{{ $t['id'] }}">Reply</label>
                        <input class="vt-input" id="reply-{{ $t['id'] }}" name="body" maxlength="2000" placeholder="Reply…" required>
                    </form>
                @endif
            @empty
                <div class="vt-empty">No comments yet.</div>
            @endforelse

            @if ($v['can_comment'])
                <form method="POST" action="{{ route('proposals.comments.store', $p['id']) }}" class="vt-panel">
                    @csrf
                    <label class="vt-label" for="pr-comment">Add to the discussion</label>
                    <textarea class="vt-textarea" id="pr-comment" name="body" rows="3" maxlength="2000" required>{{ old('body') }}</textarea>
                    @error('body')<p class="vt-err">{{ $message }}</p>@enderror
                    <button class="vt-btn vt-btn-solid" type="submit">Post comment</button>
                </form>
            @endif
        </section>
    </div>
</x-account.shell>
