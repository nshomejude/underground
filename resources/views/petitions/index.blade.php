<x-account.shell title="Petitions" active="petitions">
    @vite('resources/css/fx/directory.css')
    <div class="fx-directory-theme">
    <div class="vt">
        <header class="vt-head">
            <div>
                <p class="vt-eyebrow">Collective advocacy</p>
                <h1>Petitions</h1>
                <p class="vt-lead">Demands the membership puts to public authorities. One signature per member; successful petitions receive a verifiable certificate.</p>
            </div>
            @if ($canCreate)
                <a href="{{ route('petitions.create') }}" class="vt-btn vt-btn-solid"><x-icon name="plus" />Start a petition</a>
            @endif
        </header>

        @if (session('status'))
            <div class="vt-alert" role="status"><x-icon name="check-circle" /><span>{{ session('status') }}</span></div>
        @endif

        <form method="GET" action="{{ route('petitions.index') }}" class="vt-form" role="search">
            <div class="vt-row">
                <div class="vt-field">
                    <label class="vt-label" for="p-q">Search</label>
                    <input class="vt-input" id="p-q" name="q" type="search" value="{{ $q }}" maxlength="100">
                </div>
                <div class="vt-field">
                    <label class="vt-label" for="p-status">Status</label>
                    <select class="vt-select" id="p-status" name="status">
                        <option value="">Any</option>
                        @foreach (['open' => 'Open', 'closed' => 'Closed', 'delivered' => 'Delivered'] as $value => $label)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="vt-actions"><button type="submit" class="vt-btn">Filter</button></div>
        </form>

        <section class="vt-section" aria-labelledby="pt-all">
            <h2 id="pt-all">Petitions <span class="vt-count">{{ count($page['data']) }}</span></h2>
            @if (empty($page['data']))
                <div class="vt-empty">No petitions match yet.</div>
            @else
                <div class="vt-grid">
                    @foreach ($page['data'] as $petition)
                        @include('petitions._card', ['petition' => $petition])
                    @endforeach
                </div>
                @if ($page['meta']['next_cursor'])
                    <p><a class="vt-btn" href="{{ route('petitions.index', array_filter(['cursor' => $page['meta']['next_cursor'], 'status' => $status, 'q' => $q])) }}">More petitions</a></p>
                @endif
            @endif
        </section>

        @if (! empty($mine))
            <section class="vt-section" aria-labelledby="pt-mine">
                <h2 id="pt-mine">Started by me <span class="vt-count">{{ count($mine) }}</span></h2>
                <div class="vt-grid">
                    @foreach ($mine as $petition)
                        @include('petitions._card', ['petition' => $petition])
                    @endforeach
                </div>
            </section>
        @endif
    </div>
    </div>
</x-account.shell>
