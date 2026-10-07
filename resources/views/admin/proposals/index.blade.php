<x-admin.shell title="Proposals">
    <div class="vt">
        @if (session('status'))
            <div class="vt-alert" role="status"><x-icon name="check-circle" /><span>{{ session('status') }}</span></div>
        @endif

        <form method="GET" action="{{ route('admin.proposals.index') }}" class="vt-filters">
            <div class="vt-field">
                <label class="vt-label" for="f-status">Status</label>
                <select class="vt-select" id="f-status" name="status">
                    <option value="">All (review queue first)</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s->value }}" @selected(($filters['status'] ?? '') === $s->value)>{{ $s->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="vt-field">
                <label class="vt-label" for="f-category">Category</label>
                <select class="vt-select" id="f-category" name="category">
                    <option value="">Any</option>
                    @foreach ($categories as $c)
                        <option value="{{ $c }}" @selected(($filters['category'] ?? '') === $c)>{{ ucfirst($c) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="vt-field">
                <label class="vt-label" for="f-q">Title</label>
                <input class="vt-input" id="f-q" name="q" type="search" value="{{ $filters['q'] ?? '' }}">
            </div>
            <button type="submit" class="vt-btn">Filter</button>
        </form>

        <p class="vt-hint" style="margin-bottom: 12px">{{ $proposals->total() }} {{ \Illuminate\Support\Str::plural('proposal', $proposals->total()) }}</p>

        <div class="vt-tablewrap">
            <table class="vt-table">
                <thead>
                    <tr><th>Proposal</th><th>Category</th><th>Status</th><th>Supporters</th><th>Submitted</th><th><span class="vt-sr">Actions</span></th></tr>
                </thead>
                <tbody>
                    @forelse ($proposals as $p)
                        <tr>
                            <td>{{ $p->title }}<br><span class="vt-hint">by {{ $p->author?->name }}</span></td>
                            <td>{{ ucfirst($p->category) }}</td>
                            <td>{{ $p->statusEnum()->label() }}</td>
                            <td>{{ $p->supporters_count }}</td>
                            <td>{{ $p->submitted_at?->format('j M Y') }}</td>
                            <td><a class="vt-btn" href="{{ route('admin.proposals.show', $p->id) }}">Review</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No proposals.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $proposals->links() }}
    </div>
</x-admin.shell>
