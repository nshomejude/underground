<x-account.shell title="Proposals" active="proposals">
    <div class="vt">
        <header class="vt-head">
            <div>
                <p class="vt-eyebrow">Member governance</p>
                <h1>Proposals</h1>
                <p class="vt-lead">Suggest a policy change, co-sign the ideas you back, and discuss them. Proposals with enough support go to the secretariat, and accepted ones are put to the vote.</p>
            </div>
            <a href="{{ route('proposals.create') }}" class="vt-btn vt-btn-solid"><x-icon name="plus" />New proposal</a>
        </header>

        @if (session('status'))
            <div class="vt-alert" role="status"><x-icon name="check-circle" /><span>{{ session('status') }}</span></div>
        @endif

        <form method="GET" action="{{ route('proposals.index') }}" class="vt-filters" role="search">
            <div class="vt-field">
                <label class="vt-label" for="p-q">Search</label>
                <input class="vt-input" id="p-q" name="q" type="search" maxlength="100" value="{{ $filters['q'] ?? '' }}">
            </div>
            <div class="vt-field">
                <label class="vt-label" for="p-status">Status</label>
                <select class="vt-select" id="p-status" name="status">
                    <option value="">Any</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s->value }}" @selected(($filters['status'] ?? '') === $s->value)>{{ $s->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="vt-field">
                <label class="vt-label" for="p-category">Category</label>
                <select class="vt-select" id="p-category" name="category">
                    <option value="">Any</option>
                    @foreach ($categories as $c)
                        <option value="{{ $c }}" @selected(($filters['category'] ?? '') === $c)>{{ ucfirst($c) }}</option>
                    @endforeach
                </select>
            </div>
            <label class="vt-check"><input type="checkbox" name="mine" value="1" @checked(! empty($filters['mine']))> Mine only</label>
            <button type="submit" class="vt-btn">Filter</button>
        </form>

        @if ($proposals === [])
            <div class="vt-empty">No proposals match. Be the first to suggest a change.</div>
        @else
            <div class="vt-grid">
                @foreach ($proposals as $p)
                    <article class="vt-card">
                        <div class="vt-chips">
                            <span class="vt-chip vt-chip-gold">{{ ucfirst($p['category']) }}</span>
                            <span class="vt-chip">{{ $p['status_label'] }}</span>
                            @if ($p['sector'])<span class="vt-chip">{{ $p['sector'] }}</span>@endif
                        </div>
                        <h3><a href="{{ route('proposals.show', $p['id']) }}">{{ $p['title'] }}</a></h3>
                        <p class="vt-hint"><x-icon name="users" /> {{ $p['supporters_count'] }} {{ \Illuminate\Support\Str::plural('supporter', $p['supporters_count']) }} · by {{ $p['author']['name'] }}</p>
                    </article>
                @endforeach
            </div>
            @if ($hasMore)
                <p style="margin-top: 16px"><a class="vt-btn" href="{{ route('proposals.index', array_merge($filters, ['before' => end($proposals)['id']])) }}">Older proposals</a></p>
            @endif
        @endif
    </div>
</x-account.shell>
