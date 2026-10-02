<x-account.shell title="Webhook endpoint" active="api">
    <div class="ap-wrap">
        @include('account.api.partials.header', ['active' => 'webhooks', 'issued' => $issued])

        <a class="ac-link ac-back" href="{{ route('account.api.webhooks') }}"><x-icon name="arrow-left" class="h-4 w-4" /> All endpoints</a>

        <section class="ac-panel ac-stack" aria-labelledby="ap-wh-edit">
            <div class="ac-ph"><x-icon name="settings" class="ac-pi" /><h2 id="ap-wh-edit" class="ac-h3">Endpoint settings</h2></div>
            <form method="POST" action="{{ route('account.api.webhooks.update', $endpoint->id) }}" class="ac-stack" novalidate>
                @csrf
                @method('PATCH')
                <div class="ac-field">
                    <label for="wh-url" class="ac-label">Endpoint URL</label>
                    <input id="wh-url" name="url" type="url" class="ac-input" required value="{{ old('url', $endpoint->url) }}">
                    @error('url')<p class="ac-err">{{ $message }}</p>@enderror
                </div>
                <div class="ac-field">
                    <label for="wh-desc" class="ac-label">Description</label>
                    <input id="wh-desc" name="description" class="ac-input" maxlength="120" value="{{ old('description', $endpoint->description) }}">
                </div>
                <fieldset class="ac-field">
                    <legend class="ac-label">Events</legend>
                    <div class="ap-checks">
                        @foreach ($events as $event)
                            <label class="ap-check"><input type="checkbox" name="events[]" value="{{ $event }}" @checked(in_array($event, (array) old('events', $endpoint->events)))><span>{{ $event }}</span></label>
                        @endforeach
                    </div>
                    @error('events')<p class="ac-err">{{ $message }}</p>@enderror
                </fieldset>
                <input type="hidden" name="active" value="0">
                <label class="ap-check"><input type="checkbox" name="active" value="1" @checked(old('active', $endpoint->active))><span>Active<small>Paused endpoints receive nothing.</small></span></label>
                <div><button type="submit" class="ac-btn ac-btn-solid">Save changes</button></div>
            </form>

            <div class="ap-actions">
                <form method="POST" action="{{ route('account.api.webhooks.secret', $endpoint->id) }}" onsubmit="return confirm('Rotate the signing secret? Update your receiver straight away.');">
                    @csrf
                    <button type="submit" class="ac-btn"><x-icon name="rotate-cw" class="h-4 w-4" /> Rotate signing secret</button>
                </form>
                <form method="POST" action="{{ route('account.api.webhooks.destroy', $endpoint->id) }}" onsubmit="return confirm('Remove this endpoint and its delivery log?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="ac-btn ac-btn-danger"><x-icon name="trash-2" class="h-4 w-4" /> Remove endpoint</button>
                </form>
            </div>
        </section>

        <section class="ac-panel ac-stack" aria-labelledby="ap-wh-log">
            <div class="ac-ph"><x-icon name="clock" class="ac-pi" /><h2 id="ap-wh-log" class="ac-h3">Delivery log</h2></div>
            @forelse ($deliveries as $delivery)
                <div class="ap-item">
                    <div class="ap-item-head">
                        <b>{{ $delivery->event_type }}</b>
                        <span class="ap-status ap-status--{{ $delivery->status }}">{{ ucfirst($delivery->status) }}</span>
                    </div>
                    <p class="ap-meta">
                        Event {{ $delivery->event_uuid }}
                        &middot; {{ $delivery->attempts }} {{ \Illuminate\Support\Str::plural('attempt', $delivery->attempts) }}
                        @if ($delivery->last_status_code) &middot; HTTP {{ $delivery->last_status_code }} @endif
                        @if ($delivery->last_attempt_at) &middot; {{ $delivery->last_attempt_at->diffForHumans() }} @endif
                        @if ($delivery->status === 'retrying' && $delivery->next_attempt_at) &middot; next try {{ $delivery->next_attempt_at->diffForHumans() }} @endif
                    </p>
                    @if ($delivery->last_error)<p class="ap-meta">{{ $delivery->last_error }}</p>@endif
                    <form method="POST" action="{{ route('account.api.webhooks.replay', [$endpoint->id, $delivery->id]) }}">
                        @csrf
                        <button type="submit" class="ac-btn"><x-icon name="send" class="h-4 w-4" /> Replay</button>
                    </form>
                </div>
            @empty
                <p class="ac-lead">Nothing has been delivered to this endpoint yet.</p>
            @endforelse
        </section>

        <section class="ac-panel ac-stack" aria-labelledby="ap-wh-verify">
            <h2 id="ap-wh-verify" class="ac-h3">Verifying signatures</h2>
            <p class="ac-lead">Each request carries <code>X-Underground-Signature: t=&lt;unix time&gt;,v1=&lt;hex&gt;</code>, where v1 is the HMAC-SHA256 of <code>&lt;t&gt;.&lt;raw body&gt;</code> with your signing secret. Reject timestamps older than five minutes and deduplicate on the event id (<code>X-Underground-Event-Id</code>).</p>
        </section>
    </div>
</x-account.shell>
