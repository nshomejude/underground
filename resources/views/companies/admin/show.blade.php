@php($c = $details->company)
<x-admin.shell :title="$c->legal_name" eyebrow="Companies" :description="'Status: '.ucfirst($c->status).' · Plan: '.($plan['tier_name'] ?? 'none').' · NIU: '.($c->tax_id_last4 ? '••••'.$c->tax_id_last4 : 'not given')">
    <x-slot:actions>
        <a href="{{ route('admin.companies.index') }}" class="text-xs font-semibold uppercase tracking-wider text-gold hover:text-gold-bright">All companies</a>
    </x-slot:actions>
    @include('companies.partials.styles')

    @if (session('status'))
        <p class="mb-4 rounded-adm border border-success/40 bg-success/10 px-4 py-3 text-sm text-success">{{ session('status') }}</p>
    @endif
    @error('company')<p class="mb-4 text-sm text-danger">{{ $message }}</p>@enderror

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-adm border border-hairline bg-surface p-5 text-sm text-body lg:col-span-2">
            <h2 class="mb-4 text-base font-semibold text-cream">Profile</h2>
            <form method="POST" action="{{ route('admin.companies.update', $c->id) }}">
                @csrf @method('PUT')
                @include('companies.partials.profile-fields', ['company' => $c])
                <div class="co-actions"><button type="submit" class="rounded-adm bg-gold px-3 py-2 text-xs font-semibold uppercase tracking-wider text-ink">Save</button></div>
            </form>
        </section>

        <aside class="flex flex-col gap-6">
            <section class="rounded-adm border border-hairline bg-surface p-5 text-sm text-body">
                <h2 class="mb-3 text-base font-semibold text-cream">Status</h2>
                <form method="POST" action="{{ route('admin.companies.status', $c->id) }}" class="co-actions">
                    @csrf
                    <select name="status" class="rounded-adm border border-hairline bg-surface px-3 py-2 text-sm text-cream" aria-label="Status">
                        @foreach ($statuses as $s)<option value="{{ $s }}" @selected($c->status === $s)>{{ ucfirst($s) }}</option>@endforeach
                    </select>
                    <button type="submit" class="rounded-adm border border-hairline px-3 py-2 text-xs font-semibold uppercase tracking-wider text-gold">Change</button>
                </form>
                @error('status')<p class="text-xs text-danger">{{ $message }}</p>@enderror
            </section>

            <section class="rounded-adm border border-hairline bg-surface p-5 text-sm text-body">
                <h2 class="mb-3 text-base font-semibold text-cream">Users</h2>
                @php($memberRefs = Route::has('admin.members.show') ? \Illuminate\Support\Facades\DB::table('membership_applications')->where('status', 'approved')->whereIn('email', collect($details->members)->map(fn ($m) => $m->user?->email)->filter()->all())->pluck('reference', 'email') : collect())
                <ul class="space-y-1">
                    @foreach ($details->members as $m)
                        <li>{{ $m->user?->name }} <span class="text-muted">{{ $m->user?->email }} · {{ $m->role }}</span>
                            @if ($m->user && isset($memberRefs[$m->user->email]))
                                <a href="{{ route('admin.members.show', $memberRefs[$m->user->email]) }}" class="font-semibold text-gold hover:text-gold-bright">{{ __('admin_member.index.open') }} &rarr;</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($c->legacy_sectors)
                    <p class="mt-3 text-xs text-muted">Unmapped legacy sectors: {{ implode(', ', $c->legacy_sectors) }}</p>
                @endif
            </section>
        </aside>
    </div>

    <section class="mt-6 rounded-adm border border-hairline bg-surface p-5 text-sm text-body">
        <h2 class="mb-3 text-base font-semibold text-cream">Documents</h2>
        <table class="co-table">
            @forelse ($details->documents as $d)
                <tr>
                    <td><a href="{{ route('admin.companies.documents.download', $d->id) }}" class="text-cream hover:text-gold">{{ config('companies.document_types.'.$d->type, $d->type) }}</a>
                        <span class="block text-xs text-muted">{{ $d->original_name }} · {{ ucfirst($d->status) }}@if ($d->expires_at) · expires {{ $d->expires_at->format('j M Y') }}@endif @if ($d->review_note) · {{ $d->review_note }}@endif</span></td>
                    <td>
                        @if ($d->status === 'pending')
                            <form method="POST" action="{{ route('admin.companies.documents.review', $d->id) }}" class="co-actions">
                                @csrf
                                <input name="note" placeholder="Note (required to reject)" class="rounded-adm border border-hairline bg-surface px-2 py-1 text-xs text-cream">
                                <button name="decision" value="accept" class="text-xs font-semibold uppercase text-success">Accept</button>
                                <button name="decision" value="reject" class="text-xs font-semibold uppercase text-danger">Reject</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td class="text-muted">No documents.</td></tr>
            @endforelse
        </table>
        @error('note')<p class="text-xs text-danger">{{ $message }}</p>@enderror
    </section>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="rounded-adm border border-hairline bg-surface p-5 text-sm text-body">
            <h2 class="mb-3 text-base font-semibold text-cream">Products & services</h2>
            <ul class="space-y-1">@forelse ($details->offerings as $o)<li>{{ $o->name }} <span class="text-muted">{{ $o->kind }}{{ $o->is_published ? '' : ' · hidden' }}</span></li>@empty<li class="text-muted">None.</li>@endforelse</ul>
        </section>
        <section class="rounded-adm border border-hairline bg-surface p-5 text-sm text-body">
            <h2 class="mb-3 text-base font-semibold text-cream">Key people</h2>
            <ul class="space-y-1">@forelse ($details->people as $p)<li>{{ $p->full_name }} <span class="text-muted">{{ $p->role }} · {{ $p->email }} {{ $p->phone }}</span></li>@empty<li class="text-muted">None.</li>@endforelse</ul>
        </section>
        <section class="rounded-adm border border-hairline bg-surface p-5 text-sm text-body">
            <h2 class="mb-3 text-base font-semibold text-cream">Branches</h2>
            <ul class="space-y-1">@forelse ($details->branches as $b)<li>{{ $b->name }} <span class="text-muted">{{ $b->city }}{{ $b->is_headquarters ? ' · HQ' : '' }}</span></li>@empty<li class="text-muted">None.</li>@endforelse</ul>
        </section>
    </div>
</x-admin.shell>
