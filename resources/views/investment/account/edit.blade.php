<x-account.shell title="Investment" active="company">
    @include('companies.partials.styles')
    <header class="ac-top"><div><p class="ac-eyebrow"><a href="{{ route('account.company.investment') }}">Seeking investment</a></p><h1>{{ $round['title'] }}</h1></div></header>

    <div class="ac-narrow">
        @if (session('status'))<div class="ac-panel"><p>{{ session('status') }}</p></div>@endif
        @foreach (['company', 'status', 'deadline', 'access', 'file'] as $key)@error($key)<div class="ac-panel"><p class="co-err">{{ $message }}</p></div>@enderror @endforeach

        <div class="ac-panel ac-stack">
            <p><b>Status:</b> {{ ucfirst($round['status']) }}{{ $round['close_reason'] ? ' ('.$round['close_reason'].')' : '' }}
                @if ($round['is_hidden'])<span class="co-err">· Hidden by FECAPME: {{ $round['moderation_note'] }}</span>@endif</p>
            <div class="co-actions">
                @if ($round['status'] === 'draft')
                    <form method="POST" action="{{ route('account.company.investment.publish', $round['id']) }}">@csrf<button class="ac-btn ac-fit" type="submit">Publish to investors</button></form>
                @endif
                @if ($round['status'] !== 'closed')
                    <form method="POST" action="{{ route('account.company.investment.close', $round['id']) }}" class="co-actions">@csrf
                        <select name="reason">@if ($round['status'] === 'published')<option value="funded">Funded</option>@endif<option value="withdrawn">Withdrawn</option></select>
                        <button class="ac-btn ac-fit" type="submit">Close round</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="ac-panel ac-stack">
            <div class="ac-ph"><x-icon name="users" class="ac-pi" /><h3 class="ac-h3">Investor interest and access requests</h3></div>
            <table class="co-table">
                <tr><th>Investor</th><th>Ticket</th><th>Message</th><th>Data room</th><th></th></tr>
                @forelse ($round['interests'] as $i)
                    <tr>
                        <td>{{ $i['investor']['name'] }}<br><span class="co-muted">{{ $i['investor']['organisation'] }}</span></td>
                        <td>{{ $i['ticket_minor'] ? number_format($i['ticket_minor'], 0, '.', ' ') : '-' }}</td>
                        <td>{{ $i['message'] }}</td>
                        <td>{{ ucfirst($i['access']) }}</td>
                        <td class="co-actions">
                            @if ($i['access'] !== 'granted')<form method="POST" action="{{ route('account.company.investment.interests.decide', $i['id']) }}">@csrf<input type="hidden" name="grant" value="1"><button class="ac-btn ac-fit" type="submit">Grant access</button></form>@endif
                            @if ($i['access'] === 'requested' || $i['access'] === 'granted')<form method="POST" action="{{ route('account.company.investment.interests.decide', $i['id']) }}">@csrf<input type="hidden" name="grant" value="0"><button class="ac-btn ac-fit" type="submit">{{ $i['access'] === 'granted' ? 'Revoke' : 'Decline' }}</button></form>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="co-muted">No interest yet.</td></tr>
                @endforelse
            </table>
        </div>

        <div class="ac-panel ac-stack">
            <div class="ac-ph"><x-icon name="folder-open" class="ac-pi" /><h3 class="ac-h3">Data room (private)</h3></div>
            <ul class="ac-list">
                @forelse ($round['documents'] as $d)
                    <li class="ac-row">
                        <span>{{ \Infrastructure\Investment\Models\InvestmentDocument::KINDS[$d['kind']] ?? $d['kind'] }}: <a href="{{ route('investments.documents.show', [$round['id'], $d['id']]) }}">{{ $d['name'] }}</a></span>
                        <form method="POST" action="{{ route('account.company.investment.documents.staff-visibility', $d['id']) }}">
                            @csrf
                            <input type="hidden" name="staff_visible" value="{{ ($d['staff_visible'] ?? false) ? '0' : '1' }}">
                            <button class="ac-btn ac-fit" type="submit">{{ ($d['staff_visible'] ?? false) ? 'Hide from company staff' : 'Share with company staff' }}</button>
                        </form>
                    </li>
                @empty
                    <li class="co-muted">No documents yet.</li>
                @endforelse
            </ul>
            @if ($round['status'] !== 'closed')
                <form method="POST" action="{{ route('account.company.investment.documents.store', $round['id']) }}" enctype="multipart/form-data" class="co-actions">
                    @csrf
                    <select name="kind">@foreach (\Infrastructure\Investment\Models\InvestmentDocument::KINDS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <input type="file" name="file" accept="application/pdf,image/png,image/jpeg,image/webp" required>
                    <label><input type="checkbox" name="staff_visible" value="1"> Visible to company staff</label>
                    <button class="ac-btn ac-fit" type="submit">Upload</button>
                </form>
            @endif
        </div>

        @if ($round['status'] !== 'closed')
            <div class="ac-panel ac-stack">
                <div class="ac-ph"><x-icon name="file-text" class="ac-pi" /><h3 class="ac-h3">Edit round</h3></div>
                <form method="POST" action="{{ route('account.company.investment.update', $round['id']) }}">
                    @csrf @method('PUT')
                    @include('investment.partials.round-fields', ['round' => $round])
                    <div class="co-actions"><button class="ac-btn ac-fit" type="submit">Save</button></div>
                </form>
            </div>
        @endif
    </div>
</x-account.shell>
