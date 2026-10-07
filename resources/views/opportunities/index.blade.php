<x-account.shell title="Opportunities" active="network">
    <header class="ac-top">
        <div>
            <p class="ac-eyebrow">Member Network</p>
            <h1>B2B opportunities</h1>
            <p class="ac-sub">Post what you want to buy, sell, partner on or tender, and answer what fits your company.</p>
        </div>
        <nav class="nw-top-links" aria-label="Network sections">
            <a class="ac-btn" href="{{ route('deals.index') }}"><x-icon name="briefcase" class="ac-bi" /> Deal pipeline</a>
            <a class="ac-btn" href="{{ route('network.matches') }}"><x-icon name="sparkles" class="ac-bi" /> Recommended members</a>
        </nav>
    </header>

    @if (session('status'))
        <p class="ac-flash" role="status">{{ session('status') }}</p>
    @endif
    @if (session('network_error'))
        <p class="ac-flash ac-flash-warn" role="alert">{{ session('network_error') }}</p>
    @endif

    @if ($matched->isNotEmpty())
        <section class="ac-panel" aria-labelledby="matched-h">
            <h2 id="matched-h">Matched to your company</h2>
            <ul class="op-list">
                @foreach ($matched as $m)
                    <li>
                        <a class="ac-link" href="{{ route('opportunities.show', $m['opportunity']->id) }}">{{ $m['opportunity']->title }}</a>
                        <span class="op-meta">{{ \Domain\Network\Opportunities\OpportunityType::from($m['opportunity']->type)->label() }} · score {{ $m['score'] }} ({{ $m['band'] }})</span>
                        <p class="ac-hint">Why: {{ implode(' · ', $m['reasons']) }}</p>
                        <form method="POST" action="{{ route('network.matches.feedback') }}" class="op-inline">
                            @csrf
                            <input type="hidden" name="subject_type" value="opportunity">
                            <input type="hidden" name="subject" value="{{ $m['opportunity']->id }}">
                            <button class="ac-btn" name="useful" value="1">Useful</button>
                            <button class="ac-btn" name="useful" value="0">Not useful</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="ac-panel" aria-labelledby="mine-h">
        <h2 id="mine-h">My opportunities</h2>
        @forelse ($mine as $o)
            <p><a class="ac-link" href="{{ route('opportunities.show', $o->id) }}">{{ $o->title }}</a> <span class="op-meta">{{ $o->type }} · {{ $o->status }}</span></p>
        @empty
            <p class="ac-hint">You have not posted an opportunity yet.</p>
        @endforelse
    </section>

    <section class="ac-panel" aria-labelledby="browse-h">
        <h2 id="browse-h">Open opportunities</h2>
        <form method="GET" class="op-inline">
            <label class="ac-label" for="f-type">Type</label>
            <select id="f-type" name="type" class="ac-input">
                <option value="">All</option>
                @foreach ($types as $t)
                    <option value="{{ $t->value }}" @selected(($filters['type'] ?? '') === $t->value)>{{ $t->label() }}</option>
                @endforeach
            </select>
            <label class="ac-label" for="f-sector">Sector</label>
            <select id="f-sector" name="sector" class="ac-input">
                <option value="">All</option>
                @foreach ($sectors as $slug => $label)
                    <option value="{{ $slug }}" @selected(($filters['sector'] ?? '') === $slug)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="ac-btn">Filter</button>
        </form>
        @forelse ($browse['data'] as $o)
            <p>
                <a class="ac-link" href="{{ route('opportunities.show', $o->id) }}">{{ $o->title }}</a>
                <span class="op-meta">{{ $o->type }} · {{ $o->region ?: 'Any region' }} · {{ $o->owner?->profile?->display_name ?: $o->owner?->name }}</span>
            </p>
        @empty
            <p class="ac-hint">No open opportunities match these filters.</p>
        @endforelse
        @if ($browse['meta']['next_cursor'])
            <a class="ac-btn" href="{{ request()->fullUrlWithQuery(['cursor' => $browse['meta']['next_cursor']]) }}">More</a>
        @endif
    </section>

    <section class="ac-panel" aria-labelledby="post-h">
        <h2 id="post-h">Post an opportunity</h2>
        <form method="POST" action="{{ route('opportunities.store') }}">
            @csrf
            <div class="ac-field">
                <label class="ac-label" for="o-type">Type</label>
                <select id="o-type" name="type" class="ac-input" required>
                    @foreach ($types as $t)
                        <option value="{{ $t->value }}" @selected(old('type') === $t->value)>{{ $t->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ac-field">
                <label class="ac-label" for="o-title">Title</label>
                <input id="o-title" name="title" class="ac-input" value="{{ old('title') }}" maxlength="160" required>
                @error('title') <p class="ac-err">{{ $message }}</p> @enderror
            </div>
            <div class="ac-field">
                <label class="ac-label" for="o-desc">Description</label>
                <textarea id="o-desc" name="description" class="ac-input" rows="4" maxlength="5000" required>{{ old('description') }}</textarea>
                @error('description') <p class="ac-err">{{ $message }}</p> @enderror
            </div>
            <fieldset class="ac-field">
                <legend class="ac-label">Sectors (up to 5)</legend>
                @foreach ($sectors as $slug => $label)
                    <label><input type="checkbox" name="sectors[]" value="{{ $slug }}" @checked(in_array($slug, old('sectors', []), true))> {{ $label }}</label>
                @endforeach
                @error('sectors') <p class="ac-err">{{ $message }}</p> @enderror
            </fieldset>
            <fieldset class="ac-field">
                <legend class="ac-label">Roles you are looking for (optional)</legend>
                @foreach ($roles as $slug => $label)
                    <label><input type="checkbox" name="wanted_roles[]" value="{{ $slug }}" @checked(in_array($slug, old('wanted_roles', []), true))> {{ $label }}</label>
                @endforeach
            </fieldset>
            <div class="ac-field">
                <label class="ac-label" for="o-region">Region or country</label>
                <input id="o-region" name="region" class="ac-input" value="{{ old('region') }}" maxlength="80">
            </div>
            <div class="ac-field">
                <label class="ac-label" for="o-min">Value from / to (in {{ config('matchmaking.default_currency') }} units)</label>
                <input id="o-min" type="number" min="0" name="value_min_minor" class="ac-input" value="{{ old('value_min_minor') }}">
                <input type="number" min="0" name="value_max_minor" class="ac-input" value="{{ old('value_max_minor') }}" aria-label="Maximum value">
                <select name="currency" class="ac-input" aria-label="Currency">
                    @foreach ($currencies as $c)
                        <option value="{{ $c }}" @selected(old('currency', config('matchmaking.default_currency')) === $c)>{{ $c }}</option>
                    @endforeach
                </select>
                @error('value_max_minor') <p class="ac-err">{{ $message }}</p> @enderror
            </div>
            <div class="ac-field">
                <label class="ac-label" for="o-deadline">Deadline</label>
                <input id="o-deadline" type="date" name="deadline" class="ac-input" value="{{ old('deadline') }}">
                @error('deadline') <p class="ac-err">{{ $message }}</p> @enderror
            </div>
            <div class="ac-field">
                <label class="ac-label" for="o-vis">Who can see it</label>
                <select id="o-vis" name="visibility" class="ac-input">
                    <option value="members">All approved members</option>
                    <option value="connections" @selected(old('visibility') === 'connections')>My connections only</option>
                </select>
            </div>
            <button class="ac-btn ac-btn-solid">Post opportunity</button>
        </form>
    </section>
</x-account.shell>
