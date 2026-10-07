<x-admin.shell title="Petitions">
    <div class="vt">
        @if (session('status'))
            <div class="vt-alert" role="status"><x-icon name="check-circle" /><span>{{ session('status') }}</span></div>
        @endif

        <form method="GET" action="{{ route('admin.petitions.index') }}" class="vt-filters">
            <div class="vt-field">
                <label class="vt-label" for="f-status">Status</label>
                <select class="vt-select" id="f-status" name="status">
                    <option value="">All</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="vt-field">
                <label class="vt-label" for="f-q">Title</label>
                <input class="vt-input" id="f-q" name="q" type="search" value="{{ $q }}">
            </div>
            <button type="submit" class="vt-btn">Filter</button>
        </form>

        @if (empty($page['data']))
            <div class="vt-empty">No petitions.</div>
        @else
            <table class="vt-table">
                <thead><tr><th>Title</th><th>Status</th><th>Signatures</th><th>Closes</th><th></th></tr></thead>
                <tbody>
                    @foreach ($page['data'] as $p)
                        <tr>
                            <td>{{ $p->title }}</td>
                            <td>{{ ucfirst($p->status) }}@if ($p->outcome) ({{ $p->outcome }})@endif</td>
                            <td>{{ number_format($p->signatures_count) }} / {{ number_format($p->signature_goal) }}</td>
                            <td>{{ $p->closes_at->format('j M Y') }}</td>
                            <td><a href="{{ route('admin.petitions.show', $p->id) }}">Review</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($page['meta']['next_cursor'])
                <p><a class="vt-btn" href="{{ route('admin.petitions.index', array_filter(['cursor' => $page['meta']['next_cursor'], 'status' => $status, 'q' => $q])) }}">Next page</a></p>
            @endif
        @endif
    </div>
</x-admin.shell>
