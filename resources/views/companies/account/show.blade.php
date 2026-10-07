<x-account.shell title="My Company" active="company">
    @include('companies.partials.styles')
    <header class="ac-top"><div><p class="ac-eyebrow">Member Account</p><h1>{{ $details?->company->displayName() ?? 'Register your company' }}</h1></div></header>

    <div class="ac-narrow">
        @if (session('status'))
            <div class="ac-panel"><p>{{ session('status') }}</p></div>
        @endif
        @error('company')<div class="ac-panel"><p class="co-err">{{ $message }}</p></div>@enderror

        @if ($details === null)
            <div class="ac-panel ac-stack">
                <div class="ac-ph"><x-icon name="building-2" class="ac-pi" /><h3 class="ac-h3">Company details</h3></div>
                <p class="co-muted">Register the company you act for. You become its owner and can invite colleagues.</p>
                <form method="POST" action="{{ route('account.company.store') }}">
                    @csrf
                    @include('companies.partials.profile-fields', ['company' => null])
                    <div class="co-actions"><button class="ac-btn ac-fit" type="submit">Register company</button></div>
                </form>
            </div>
        @else
            @php($c = $details->company)
            @php($can = $details->canManage)

            <div class="ac-panel ac-stack">
                <div class="ac-ph"><x-icon name="building-2" class="ac-pi" /><h3 class="ac-h3">Overview</h3></div>
                <ul class="ac-list">
                    <li class="ac-row"><span><b>Status</b><br>{{ ucfirst($c->status) }}</span></li>
                    <li class="ac-row"><span><b>Your role</b><br>{{ ucfirst($details->role?->value ?? 'staff admin') }}</span></li>
                    <li class="ac-row"><span><b>Plan</b><br>{{ $plan['tier_name'] ?? 'No approved membership yet' }}</span>
                        @if (Route::has('plans.index'))<a class="ac-btn ac-fit" href="{{ route('plans.index') }}">Plans</a>@endif
                    </li>
                </ul>
            </div>

            <div class="ac-panel ac-stack">
                <div class="ac-ph"><x-icon name="file-text" class="ac-pi" /><h3 class="ac-h3">Profile</h3></div>
                @if ($can)
                    <form method="POST" action="{{ route('account.company.update') }}">
                        @csrf @method('PUT')
                        @include('companies.partials.profile-fields', ['company' => $c])
                        <div class="co-actions"><button class="ac-btn ac-fit" type="submit">Save profile</button></div>
                    </form>
                    <form method="POST" action="{{ route('account.company.logo') }}" enctype="multipart/form-data" class="co-actions">
                        @csrf
                        @if ($c->logoUrl())<img src="{{ $c->logoUrl() }}" alt="Logo" width="48" height="48">@endif
                        <input type="file" name="logo" accept="image/png,image/jpeg,image/webp">
                        <button class="ac-btn ac-fit" type="submit">Upload logo</button>
                        @error('logo')<small class="co-err">{{ $message }}</small>@enderror
                    </form>
                @else
                    <p>{{ $c->legal_name }} · {{ $c->regionName() }} · {{ $c->city }}</p>
                    <p class="co-muted">Only the owner or a company admin can edit the profile.</p>
                @endif
            </div>

            @foreach ([
                ['offerings', 'offering', 'Products & services', 'briefcase', $details->offerings],
                ['people', 'person', 'Leadership & key people', 'users', $details->people],
                ['branches', 'branch', 'Branches', 'map-pin', $details->branches],
            ] as [$segment, $kind, $heading, $icon, $items])
                <div class="ac-panel ac-stack">
                    <div class="ac-ph"><x-icon :name="$icon" class="ac-pi" /><h3 class="ac-h3">{{ $heading }}</h3></div>
                    <table class="co-table">
                        @forelse ($items as $r)
                            <tr>
                                <td>
                                    <b>{{ $r->name ?? $r->full_name }}</b>
                                    <span class="co-muted">
                                        @if ($kind === 'offering') {{ ucfirst($r->kind) }} {{ $r->is_published ? '' : '· hidden' }}
                                        @elseif ($kind === 'person') {{ ucfirst($r->role) }} {{ $r->is_public ? '· public' : '· private' }}
                                        @else {{ $r->city }} {{ $r->is_headquarters ? '· HQ' : '' }} @endif
                                    </span>
                                    @if ($can)
                                        <details class="co-edit"><summary>Edit</summary>
                                            <form method="POST" action="{{ route('account.company.records.update', [$segment, $r->id]) }}">
                                                @csrf @method('PUT')
                                                @include('companies.partials.record-fields', ['kind' => $kind, 'r' => $r])
                                                <div class="co-actions"><button class="ac-btn ac-fit" type="submit">Save</button></div>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                                <td>
                                    @if ($can)
                                        <form method="POST" action="{{ route('account.company.records.destroy', [$segment, $r->id]) }}" class="co-inline" onsubmit="return confirm('Remove?');">
                                            @csrf @method('DELETE')<button type="submit" class="ac-btn ac-fit">Remove</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td class="co-muted">Nothing yet.</td></tr>
                        @endforelse
                    </table>
                    @if ($can)
                        <details class="co-edit"><summary>Add</summary>
                            <form method="POST" action="{{ route('account.company.records.store', $segment) }}">
                                @csrf
                                @include('companies.partials.record-fields', ['kind' => $kind, 'r' => null])
                                <div class="co-actions"><button class="ac-btn ac-fit" type="submit">Add</button></div>
                            </form>
                        </details>
                    @endif
                </div>
            @endforeach

            <div class="ac-panel ac-stack">
                <div class="ac-ph"><x-icon name="folder-open" class="ac-pi" /><h3 class="ac-h3">Documents (private)</h3></div>
                <table class="co-table">
                    @forelse ($details->documents as $d)
                        <tr>
                            <td><b>{{ config('companies.document_types.'.$d->type, $d->type) }}</b> · {{ $d->original_name }}
                                <br><span class="co-muted">{{ ucfirst($d->status) }}@if ($d->expires_at) · expires {{ $d->expires_at->format('j M Y') }}@endif @if ($d->review_note) · {{ $d->review_note }}@endif</span></td>
                            <td>
                                <a class="ac-btn ac-fit" href="{{ route('account.company.documents.download', $d->id) }}">Download</a>
                                @if ($can && $d->status !== 'accepted')
                                    <form method="POST" action="{{ route('account.company.documents.destroy', $d->id) }}" class="co-inline">@csrf @method('DELETE')<button type="submit" class="ac-btn ac-fit">Remove</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="co-muted">No documents yet.</td></tr>
                    @endforelse
                </table>
                @if ($can)
                    <form method="POST" action="{{ route('account.company.documents.store') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="co-grid">
                            <label class="co-field"><span>Type</span>
                                <select name="type" required>@foreach ((array) config('companies.document_types') as $v => $t)<option value="{{ $v }}">{{ $t }}</option>@endforeach</select>
                            </label>
                            <label class="co-field"><span>File (PDF, JPEG, PNG, WebP)</span><input type="file" name="file" required accept="application/pdf,image/*"></label>
                            <label class="co-field"><span>Issued</span><input type="date" name="issued_at"></label>
                            <label class="co-field"><span>Expires</span><input type="date" name="expires_at"></label>
                        </div>
                        @foreach (['type', 'file', 'issued_at', 'expires_at'] as $f)@error($f)<small class="co-err">{{ $message }}</small>@enderror @endforeach
                        <div class="co-actions"><button class="ac-btn ac-fit" type="submit">Upload</button></div>
                    </form>
                @endif
            </div>

            <div class="ac-panel ac-stack">
                <div class="ac-ph"><x-icon name="key-round" class="ac-pi" /><h3 class="ac-h3">Company users</h3></div>
                <table class="co-table">
                    @foreach ($details->members as $m)
                        <tr>
                            <td>{{ $m->user?->name }} <span class="co-muted">{{ $m->user?->email }} · {{ ucfirst($m->role) }}</span></td>
                            <td>
                                @if ($details->canManageMembers && $m->role !== 'owner')
                                    <form method="POST" action="{{ route('account.company.members.destroy', $m->user_id) }}" class="co-inline">@csrf @method('DELETE')<button type="submit" class="ac-btn ac-fit">Remove</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
                @if ($details->canManageMembers)
                    <form method="POST" action="{{ route('account.company.members.store') }}" class="co-actions">
                        @csrf
                        <input type="email" name="email" placeholder="colleague@company.cm" required>
                        <select name="role"><option value="admin">Admin</option><option value="staff">Staff</option></select>
                        <button class="ac-btn ac-fit" type="submit">Add user</button>
                        @error('email')<small class="co-err">{{ $message }}</small>@enderror
                    </form>
                @endif
            </div>
        @endif
    </div>
</x-account.shell>
