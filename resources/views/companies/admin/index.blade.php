<x-admin.shell title="Companies" eyebrow="Members" description="The member company registry: filter by sector, region, status and tier, open a company, or export the selection as CSV.">
    <x-slot:actions>
        <a href="{{ route('admin.companies.export', $filters->toArray()) }}" class="rounded-adm border border-hairline px-3 py-2 text-xs font-semibold uppercase tracking-wider text-gold hover:text-gold-bright">Export CSV</a>
    </x-slot:actions>

    <form method="GET" action="{{ route('admin.companies.index') }}" class="mb-4 grid gap-3 rounded-adm border border-hairline bg-surface p-4 sm:grid-cols-2 lg:grid-cols-6">
        @php($input = 'rounded-adm border border-hairline bg-surface px-3 py-2 text-sm text-cream')
        <input type="search" name="q" value="{{ $filters->q }}" placeholder="Name or RCCM" class="{{ $input }} lg:col-span-2" aria-label="Search">
        <select name="sector" class="{{ $input }}" aria-label="Sector">
            <option value="">All sectors</option>
            @foreach ($sectorOptions as $slug => $name)<option value="{{ $slug }}" @selected($filters->sector === $slug)>{{ $name }}</option>@endforeach
        </select>
        <select name="region" class="{{ $input }}" aria-label="Region">
            <option value="">All regions</option>
            @foreach ((array) config('companies.regions') as $slug => $name)<option value="{{ $slug }}" @selected($filters->region === $slug)>{{ $name }}</option>@endforeach
        </select>
        <select name="status" class="{{ $input }}" aria-label="Status">
            <option value="">All statuses</option>
            @foreach (\Domain\Companies\ValueObjects\CompanyStatus::values() as $s)<option value="{{ $s }}" @selected($filters->status === $s)>{{ ucfirst($s) }}</option>@endforeach
        </select>
        <select name="tier" class="{{ $input }}" aria-label="Tier">
            <option value="">All tiers</option>
            @foreach ($tierOptions as $slug => $name)<option value="{{ $slug }}" @selected($filters->tier === $slug)>{{ $name }}</option>@endforeach
        </select>
        <button type="submit" class="rounded-adm bg-gold px-3 py-2 text-xs font-semibold uppercase tracking-wider text-ink lg:col-start-6">Filter</button>
    </form>

    <div class="overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
        <table class="w-full min-w-[720px] border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-hairline bg-surface-raised/40 text-[11px] font-medium uppercase tracking-wider text-muted">
                    <th class="px-4 py-3 font-semibold">Company</th>
                    <th class="px-4 py-3 font-semibold">RCCM</th>
                    <th class="px-4 py-3 font-semibold">Region</th>
                    <th class="px-4 py-3 font-semibold">Users</th>
                    <th class="px-4 py-3 font-semibold">Pending docs</th>
                    <th class="px-4 py-3 font-semibold">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($companies as $company)
                    <tr class="border-b border-hairline transition-colors last:border-b-0 hover:bg-surface-raised">
                        <td class="px-4 py-3"><a href="{{ route('admin.companies.show', $company->id) }}" class="text-cream hover:text-gold">{{ $company->legal_name }}</a>
                            @if ($company->trade_name)<span class="block text-xs text-muted">{{ $company->trade_name }}</span>@endif</td>
                        <td class="px-4 py-3 text-body">{{ $company->registration_number ?? '—' }}</td>
                        <td class="px-4 py-3 text-body">{{ $company->regionName() ?? '—' }}</td>
                        <td class="px-4 py-3 text-muted">{{ $company->members_count }}</td>
                        <td class="px-4 py-3 text-muted">{{ $company->pending_documents_count }}</td>
                        <td class="px-4 py-3"><x-status-badge :label="ucfirst($company->status)" :tone="$company->status === 'active' ? 'success' : ($company->status === 'suspended' ? 'danger' : 'neutral')" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-muted">No companies match.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $companies->links() }}</div>
</x-admin.shell>
