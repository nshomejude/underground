<x-account.shell title="Webhooks" active="api">
    <div class="ap-wrap">
        @include('account.api.partials.header', ['active' => 'webhooks', 'issued' => $issued])

        <section class="ac-panel ac-stack" aria-labelledby="ap-wh-new">
            <div class="ac-ph"><x-icon name="send" class="ac-pi" /><h2 id="ap-wh-new" class="ac-h3">Add an endpoint</h2></div>
            <p class="ac-lead">We send a signed HTTPS POST for each event you subscribe to. Only events about your own account are delivered.</p>

            <form method="POST" action="{{ route('account.api.webhooks.store') }}" class="ac-stack" novalidate>
                @csrf
                <div class="ac-field">
                    <label for="wh-url" class="ac-label">Endpoint URL</label>
                    <input id="wh-url" name="url" type="url" class="ac-input" required value="{{ old('url') }}" placeholder="https://example.com/hooks/underground">
                    @error('url')<p class="ac-err">{{ $message }}</p>@enderror
                </div>
                <div class="ac-field">
                    <label for="wh-desc" class="ac-label">Description <span class="ac-hint">optional</span></label>
                    <input id="wh-desc" name="description" class="ac-input" maxlength="120" value="{{ old('description') }}">
                </div>
                <fieldset class="ac-field">
                    <legend class="ac-label">Events</legend>
                    <div class="ap-checks">
                        @foreach ($events as $event)
                            <label class="ap-check"><input type="checkbox" name="events[]" value="{{ $event }}" @checked(in_array($event, (array) old('events', [])))><span>{{ $event }}</span></label>
                        @endforeach
                    </div>
                    @error('events')<p class="ac-err">{{ $message }}</p>@enderror
                </fieldset>
                <div><button type="submit" class="ac-btn ac-btn-solid">Add endpoint <x-icon name="plus" class="h-4 w-4" /></button></div>
            </form>
        </section>

        <section class="ac-panel ac-stack" aria-labelledby="ap-wh-list">
            <div class="ac-ph"><x-icon name="globe" class="ac-pi" /><h2 id="ap-wh-list" class="ac-h3">Endpoints <span class="ap-meta">({{ $endpoints->count() }} of {{ $limit }})</span></h2></div>
            @forelse ($endpoints as $endpoint)
                <div class="ap-item">
                    <div class="ap-item-head">
                        <b>{{ $endpoint->description ?: $endpoint->url }}</b>
                        <span class="ap-status ap-status--{{ $endpoint->active ? 'delivered' : 'failed' }}">{{ $endpoint->active ? 'Active' : 'Paused' }}</span>
                    </div>
                    <p class="ap-meta">{{ $endpoint->url }} &middot; {{ $endpoint->deliveries_count }} deliveries</p>
                    <div class="ap-chips">@foreach ((array) $endpoint->events as $event)<span class="ap-chip">{{ $event }}</span>@endforeach</div>
                    <div><a class="ac-btn" href="{{ route('account.api.webhooks.show', $endpoint->id) }}">Manage and delivery log <x-icon name="arrow-right" class="h-4 w-4" /></a></div>
                </div>
            @empty
                <p class="ac-lead">No endpoints yet.</p>
            @endforelse
        </section>
    </div>
</x-account.shell>
