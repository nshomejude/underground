<x-account.shell title="Annual financials" active="company">
    @include('companies.partials.styles')
    <header class="ac-top"><div><p class="ac-eyebrow">My Company</p><h1>Annual financial reports</h1></div></header>

    <div class="ac-narrow">
        @if (session('status'))<div class="ac-panel"><p>{{ session('status') }}</p></div>@endif
        @foreach (['company', 'status', 'fiscal_year', 'revenue_minor', 'file'] as $key)@error($key)<div class="ac-panel"><p class="co-err">{{ $message }}</p></div>@enderror @endforeach

        @if ($data === null)
            <div class="ac-panel"><p>Register your company first.</p><a class="ac-btn ac-fit" href="{{ route('account.company.show') }}">My company</a></div>
        @else
            <div class="ac-panel ac-stack">
                <div class="ac-ph"><x-icon name="building-2" class="ac-pi" /><h3 class="ac-h3">Revenue trend</h3></div>
                <div style="color: var(--gold, #b8933a)">{{ $chart }}</div>
                <p class="co-muted">
                    @if ($data['trend']['cagr'] !== null) Compound annual growth: <b>{{ $data['trend']['cagr'] }}%</b>. @endif
                    Only submitted figures are charted. Your figures are private to your company and FECAPME staff unless you share them on an investment profile.
                </p>
            </div>

            <div class="ac-panel ac-stack">
                <div class="ac-ph"><x-icon name="file-text" class="ac-pi" /><h3 class="ac-h3">Reports</h3></div>
                <table class="co-table">
                    <tr><th>Year</th><th>Revenue</th><th>Profit before tax</th><th>YoY</th><th>Status</th><th></th></tr>
                    @forelse ($data['reports'] as $r)
                        <tr>
                            <td>{{ $r['fiscal_year'] }}</td>
                            <td>{{ $r['revenue_minor'] === null ? '-' : \Shared\Money\Money::format((int) ($r['revenue_minor']), $r['currency']) }}</td>
                            <td>{{ $r['net_profit_minor'] === null ? '-' : number_format($r['net_profit_minor'], 0, '.', ' ') }}</td>
                            <td>{{ ($data['trend']['series'][$r['fiscal_year']]['yoy'] ?? null) === null ? '-' : $data['trend']['series'][$r['fiscal_year']]['yoy'].'%' }}</td>
                            <td>{{ ucfirst($r['status']) }} · rev {{ $r['revision'] }}
                                @if ($r['status'] === 'queried')<br><span class="co-err">FECAPME: {{ $r['review_note'] }}</span>@endif
                                @if ($r['revisions'])<details class="co-edit"><summary>{{ count($r['revisions']) }} earlier revision(s)</summary>
                                    @foreach ($r['revisions'] as $v)<div class="co-muted">rev {{ $v['revision'] }} ({{ $v['status'] }}): revenue {{ number_format((int) ($v['figures']['revenue_minor'] ?? 0), 0, '.', ' ') }}</div>@endforeach
                                </details>@endif
                            </td>
                            <td class="co-actions">
                                @if ($data['can_manage'])
                                    <a href="{{ route('account.company.financials', ['year' => $r['fiscal_year']]) }}">{{ $r['status'] === 'draft' ? 'Edit' : 'Correct' }}</a>
                                    @if ($r['status'] === 'draft')
                                        <form method="POST" action="{{ route('account.company.financials.submit', $r['fiscal_year']) }}">@csrf<button class="ac-btn ac-fit" type="submit">Submit</button></form>
                                        @if ($r['revision'] === 1)<form method="POST" action="{{ route('account.company.financials.destroy', $r['fiscal_year']) }}">@csrf @method('DELETE')<button class="ac-btn ac-fit" type="submit">Delete</button></form>@endif
                                    @endif
                                @endif
                                @if ($r['has_attachment'])<a href="{{ route('account.company.financials.attachment', $r['fiscal_year']) }}">Statements</a>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="co-muted">No reports yet.</td></tr>
                    @endforelse
                </table>
            </div>

            @if ($data['can_manage'])
                <div class="ac-panel ac-stack">
                    <div class="ac-ph"><x-icon name="file-text" class="ac-pi" /><h3 class="ac-h3">{{ $editing ? ($editing['status'] === 'draft' ? 'Edit' : 'Correct') : 'New' }} report for {{ $editYear }}</h3></div>
                    @if ($editing && $editing['status'] !== 'draft')<p class="co-muted">This report was submitted. Saving creates revision {{ $editing['revision'] + 1 }} as a draft; the previous figures are kept.</p>@endif
                    <form method="POST" action="{{ route('account.company.financials.save') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="co-grid">
                            <label class="co-field">Fiscal year<input name="fiscal_year" type="number" min="1990" max="{{ now()->year }}" value="{{ old('fiscal_year', $editYear) }}" required></label>
                            @foreach (\Application\Investment\Support\FinancialInput::LABELS as $field => $label)
                                <label class="co-field">{{ $label }}{{ $field === 'employees' ? '' : ' (XAF)' }}<input name="{{ $field }}" type="number" @if ($field !== 'net_profit_minor') min="0" @endif value="{{ old($field, $editing[$field] ?? '') }}"></label>
                            @endforeach
                            <label class="co-field co-wide">Financial statements (optional PDF)<input type="file" name="attachment" accept="application/pdf,image/png,image/jpeg"></label>
                        </div>
                        <div class="co-actions"><button class="ac-btn ac-fit" type="submit">Save draft</button></div>
                    </form>
                </div>
            @endif
        @endif
    </div>
</x-account.shell>
