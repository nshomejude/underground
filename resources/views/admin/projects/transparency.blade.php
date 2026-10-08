@php
    $slug = $project->slug;
    $r = fn (string $name, array $extra = []) => route('admin.projects.transparency.'.$name, ['project' => $slug] + $extra);
    $input = 'w-full rounded-adm border border-hairline bg-surface-raised px-3 py-2 text-sm text-cream';
    $card = 'flex flex-col gap-4 rounded-adm border border-hairline bg-surface px-5 py-5 shadow-adm-xs';
    $money = fn ($v) => \Shared\Money\Money::format((int) $v, $funding['currency']);
@endphp
<x-admin.shell :title="'Transparency — '.$project->title">
    <x-slot:actions>
        @if ($project->isVisible())
            <x-button variant="secondary" href="{{ route('projects.show', $slug) }}">View public page</x-button>
        @endif
    </x-slot:actions>

    @if (session('status'))<p class="mb-4 text-sm text-success">{{ session('status') }}</p>@endif
    @if ($errors->any())
        <div class="mb-4 rounded-adm border border-danger/40 bg-danger/10 px-4 py-3 text-sm text-danger">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-admin.stat-card label="Raised" :value="$money($funding['raised_minor'])" icon="coins" />
        <x-admin.stat-card label="Goal" :value="$funding['goal_minor'] ? $money($funding['goal_minor']) : '—'" icon="radar" />
        <x-admin.stat-card label="Funded" :value="$funding['percent_funded'].'%'" icon="coins" />
        <x-admin.stat-card label="Spent" :value="$money($funding['spent_minor'])" icon="clock" />
    </div>

    @php $lines = fn (string $f) => old($f, \Interfaces\Http\Projects\AdminRules::toLines($f, $project->{$f})); @endphp
    <form method="POST" action="{{ $r('programme') }}" class="{{ $card }} mb-6" id="programme-content">
        @csrf
        <h2 class="text-sm font-semibold text-cream">{{ __('programmes.admin.title') }}</h2>
        <p class="text-xs text-muted">{{ __('programmes.admin.help') }}</p>
        <div class="grid gap-4 lg:grid-cols-3">
            <label class="text-xs text-muted lg:col-span-3">{{ __('programmes.admin.tagline') }}<input class="{{ $input }}" name="tagline" value="{{ old('tagline', $project->tagline) }}" maxlength="255"></label>
            <label class="text-xs text-muted">{{ __('programmes.admin.launch_date') }}<input class="{{ $input }}" type="date" name="launch_date" value="{{ old('launch_date', $project->launch_date?->toDateString()) }}"></label>
            <label class="text-xs text-muted">{{ __('programmes.admin.duration') }}<input class="{{ $input }}" name="duration" value="{{ old('duration', $project->duration) }}"></label>
            <label class="text-xs text-muted">{{ __('programmes.admin.zone') }}<input class="{{ $input }}" name="zone" value="{{ old('zone', $project->zone) }}"></label>
            <label class="text-xs text-muted">{{ __('programmes.admin.target_audience') }}<input class="{{ $input }}" name="target_audience" value="{{ old('target_audience', $project->target_audience) }}"></label>
            <label class="text-xs text-muted">{{ __('programmes.admin.contact_email') }}<input class="{{ $input }}" type="email" name="contact_email" value="{{ old('contact_email', $project->contact_email) }}"></label>
            <label class="text-xs text-muted">{{ __('programmes.admin.brochure_path') }}<input class="{{ $input }}" name="brochure_path" value="{{ old('brochure_path', $project->brochure_path) }}" placeholder="/storage/…pdf"></label>
            <label class="text-xs text-muted">{{ __('programmes.admin.video_url') }}<input class="{{ $input }}" type="url" name="video_url" value="{{ old('video_url', $project->video_url) }}" placeholder="https://www.youtube.com/embed/…"></label>
            <label class="text-xs text-muted">{{ __('programmes.admin.video_poster') }}<input class="{{ $input }}" name="video_poster" value="{{ old('video_poster', $project->video_poster) }}"></label>
        </div>
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach (\Interfaces\Http\Projects\AdminRules::PROGRAMME_LISTS as $list => $cols)
                <label class="text-xs text-muted">{{ __('programmes.admin.'.$list) }} <span class="font-mono">({{ implode(' | ', $cols) }})</span>
                    <textarea class="{{ $input }} font-mono" name="{{ $list }}" rows="5">{{ $lines($list) }}</textarea>
                </label>
            @endforeach
        </div>
        <x-button variant="primary" type="submit">{{ __('programmes.admin.save') }}</x-button>
    </form>

    @php
        $pf = $programme_files ?? collect();
        $R = \Domain\Projects\ProgrammeFileRules::class;
        $fileUrl = fn ($f) => route('projects.files.show', ['slug' => $slug, 'file' => $f->id]);
    @endphp
    <section class="{{ $card }} mb-6" id="programme-files" aria-labelledby="programme-files-title">
        <h2 id="programme-files-title" class="text-sm font-semibold text-cream">{{ __('programmes.files.title') }}</h2>
        <p class="text-xs text-muted">{{ __('programmes.files.help') }}</p>
        @if (! $project->isVisible())
            <p class="text-xs text-gold">{{ __('programmes.files.hidden_note') }}</p>
        @endif

        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ([$R::BROCHURE => 'application/pdf', $R::POSTER => 'image/jpeg,image/png,image/webp'] as $kind => $accept)
                @php($current = $pf->get($kind)?->last())
                <form method="POST" action="{{ $r('files.store') }}" enctype="multipart/form-data" class="flex flex-col gap-2 rounded-adm border border-hairline p-3" data-testid="pf-{{ $kind }}">
                    @csrf
                    <input type="hidden" name="kind" value="{{ $kind }}">
                    <p class="text-xs font-semibold text-cream">{{ __('programmes.files.'.$kind) }}</p>
                    @if ($current)
                        <p class="text-xs text-body">{{ $current->original_name }} · {{ $R::describe($current->mime, $current->size) }}
                            @if ($project->isVisible()) · <a class="text-gold underline" href="{{ $fileUrl($current) }}">{{ __('programmes.files.open') }}</a>@endif</p>
                    @endif
                    <input type="file" name="file" accept="{{ $accept }}" required class="text-xs text-body">
                    <x-button variant="secondary" type="submit">{{ $current ? __('programmes.files.replace') : __('programmes.files.upload') }}</x-button>
                </form>
            @endforeach
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="flex flex-col gap-2 rounded-adm border border-hairline p-3" data-testid="pf-document">
                <p class="text-xs font-semibold text-cream">{{ __('programmes.files.documents') }} ({{ $pf->get($R::DOCUMENT)?->count() ?? 0 }}/{{ $R::MAX_DOCUMENTS }})</p>
                <ul class="flex flex-col gap-1 text-xs text-body">
                    @foreach ($pf->get($R::DOCUMENT, []) as $doc)
                        <li class="flex items-center justify-between gap-2">
                            <span>{{ $doc->title }} <span class="text-muted">— {{ $R::describe($doc->mime, $doc->size) }}</span></span>
                            <form method="POST" action="{{ $r('files.destroy', ['file' => $doc->id]) }}">@csrf @method('DELETE')<button class="text-danger" type="submit">{{ __('programmes.files.remove') }}</button></form>
                        </li>
                    @endforeach
                </ul>
                <form method="POST" action="{{ $r('files.store') }}" enctype="multipart/form-data" class="flex flex-col gap-2">
                    @csrf
                    <input type="hidden" name="kind" value="document">
                    <label class="text-xs text-muted">{{ __('programmes.files.doc_title') }}<input class="{{ $input }}" name="title" maxlength="200" required></label>
                    <input type="file" name="file" required accept=".pdf,.doc,.docx,.xls,.xlsx,.pptx,.jpg,.jpeg,.png,.webp" class="text-xs text-body">
                    <x-button variant="secondary" type="submit">{{ __('programmes.files.add_document') }}</x-button>
                </form>
            </div>

            <div class="flex flex-col gap-2 rounded-adm border border-hairline p-3" data-testid="pf-partner">
                <p class="text-xs font-semibold text-cream">{{ __('programmes.files.partners') }} ({{ $pf->get($R::PARTNER)?->count() ?? 0 }}/{{ $R::MAX_PARTNERS }})</p>
                <ul class="flex flex-col gap-1 text-xs text-body">
                    @foreach ($pf->get($R::PARTNER, []) as $partner)
                        <li class="flex items-center justify-between gap-2">
                            <span>{{ $partner->title }} @if ($partner->partner_url)<span class="text-muted">— {{ $partner->partner_url }}</span>@endif @if ($partner->hasFile())<span class="text-muted">· logo</span>@endif</span>
                            <form method="POST" action="{{ $r('files.destroy', ['file' => $partner->id]) }}">@csrf @method('DELETE')<button class="text-danger" type="submit">{{ __('programmes.files.remove') }}</button></form>
                        </li>
                    @endforeach
                </ul>
                <form method="POST" action="{{ $r('files.store') }}" enctype="multipart/form-data" class="flex flex-col gap-2">
                    @csrf
                    <input type="hidden" name="kind" value="partner">
                    <label class="text-xs text-muted">{{ __('programmes.files.partner_name') }}<input class="{{ $input }}" name="partner_name" maxlength="200" required></label>
                    <label class="text-xs text-muted">{{ __('programmes.files.partner_url') }}<input class="{{ $input }}" type="url" name="partner_url" maxlength="500" placeholder="https://"></label>
                    <label class="text-xs text-muted">{{ __('programmes.files.partner_logo') }}<input type="file" name="file" accept="image/jpeg,image/png,image/webp" class="text-xs text-body"></label>
                    <x-button variant="secondary" type="submit">{{ __('programmes.files.add_partner') }}</x-button>
                </form>
            </div>
        </div>
        @if ($pf->has($R::BROCHURE) || $pf->has($R::POSTER))
            <div class="flex flex-wrap gap-3 text-xs">
                @foreach ([$R::BROCHURE, $R::POSTER] as $kind)
                    @if ($f = $pf->get($kind)?->last())
                        <form method="POST" action="{{ $r('files.destroy', ['file' => $f->id]) }}">@csrf @method('DELETE')<button class="text-danger" type="submit">{{ __('programmes.files.remove') }} — {{ __('programmes.files.'.$kind) }}</button></form>
                    @endif
                @endforeach
            </div>
        @endif
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ $r('funding') }}" class="{{ $card }}">
            @csrf
            <h2 class="text-sm font-semibold text-cream">Funding &amp; visibility</h2>
            <label class="text-xs text-muted">Funding goal (XAF)<input class="{{ $input }}" type="number" min="0" name="funding_goal_minor" value="{{ $project->funding_goal_minor }}"></label>
            <input type="hidden" name="currency" value="{{ $project->currency ?? 'XAF' }}">
            <label class="text-xs text-muted">Start date<input class="{{ $input }}" type="date" name="start_date" value="{{ $project->start_date?->toDateString() }}"></label>
            <label class="text-xs text-muted">End date<input class="{{ $input }}" type="date" name="end_date" value="{{ $project->end_date?->toDateString() }}"></label>
            <label class="text-xs text-muted">Region<input class="{{ $input }}" name="region" value="{{ $project->region }}"></label>
            <label class="text-xs text-muted">Public summary<textarea class="{{ $input }}" name="summary" rows="3">{{ $project->summary }}</textarea></label>
            <x-admin.checkbox-field name="is_public" label="Publish transparency page" :checked="$project->is_public" />
            <x-button variant="primary" type="submit">Save funding</x-button>
        </form>

        <div class="{{ $card }}">
            <h2 class="text-sm font-semibold text-cream">Status: {{ $project->status->label() }}</h2>
            @foreach ($project->status->next() as $next)
                <form method="POST" action="{{ $r('status') }}">@csrf<input type="hidden" name="status" value="{{ $next->value }}"><x-button variant="secondary" type="submit">Move to {{ $next->label() }}</x-button></form>
            @endforeach

            <h2 class="mt-4 text-sm font-semibold text-cream">Milestones</h2>
            @foreach ($milestones as $m)
                <div class="flex items-center justify-between text-sm text-body">
                    <span>{{ $m->completed_at ? '✓' : '○' }} {{ $m->title }} <span class="text-muted">{{ $m->due_date?->toDateString() }}</span></span>
                    @unless ($m->completed_at)
                        <form method="POST" action="{{ $r('milestones.complete', ['milestone' => $m->id]) }}">@csrf<button class="text-xs text-gold">Complete</button></form>
                    @endunless
                </div>
            @endforeach
            <form method="POST" action="{{ $r('milestones') }}" class="flex flex-col gap-2">
                @csrf
                <input class="{{ $input }}" name="title" placeholder="Milestone title" required>
                <input class="{{ $input }}" type="date" name="due_date">
                <x-button variant="secondary" type="submit">Add milestone</x-button>
            </form>
        </div>

        <div class="{{ $card }}">
            <h2 class="text-sm font-semibold text-cream">Goals &amp; KPIs</h2>
            @foreach ($kpis as $k)
                <div class="flex flex-col gap-1 border-b border-hairline pb-2 text-sm text-body">
                    <span>{{ $k['name'] }}: {{ $k['actual'] }} / {{ $k['target'] }} {{ $k['unit'] }} ({{ $k['progress_percent'] }}%) &middot; {{ count($k['history']) }} readings</span>
                    <form method="POST" action="{{ $r('kpi-readings', ['kpi' => $k['id']]) }}" class="flex gap-2">
                        @csrf
                        <input class="{{ $input }}" type="number" step="any" name="value" placeholder="Actual" required>
                        <input class="{{ $input }}" type="date" name="as_of" value="{{ now()->toDateString() }}" required>
                        <x-button variant="secondary" type="submit">Record</x-button>
                    </form>
                </div>
            @endforeach
            <form method="POST" action="{{ $r('kpis') }}" class="grid grid-cols-2 gap-2">
                @csrf
                <input class="{{ $input }} col-span-2" name="name" placeholder="KPI name" required>
                <input class="{{ $input }}" name="unit" placeholder="Unit">
                <input class="{{ $input }}" type="number" step="any" name="baseline" placeholder="Baseline">
                <input class="{{ $input }}" type="number" step="any" name="target" placeholder="Target" required>
                <x-button variant="secondary" type="submit">Add KPI</x-button>
            </form>
        </div>

        <div class="{{ $card }}">
            <h2 class="text-sm font-semibold text-cream">Beneficiaries (planned vs actual)</h2>
            @foreach (array_merge($beneficiaries['categories'], $beneficiaries['regions']) as $row)
                <p class="text-sm text-body">{{ $row['label'] }}: {{ $row['actual'] }} / {{ $row['planned'] }}</p>
            @endforeach
            <form method="POST" action="{{ $r('beneficiaries') }}" class="grid grid-cols-2 gap-2">
                @csrf
                <select class="{{ $input }}" name="category">
                    @foreach (\Domain\Projects\Catalog::BENEFICIARY_CATEGORIES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
                <input class="{{ $input }}" name="label" placeholder="Region name (region only)">
                <input class="{{ $input }}" type="number" min="0" name="planned" placeholder="Planned" required>
                <input class="{{ $input }}" type="number" min="0" name="actual" placeholder="Actual" required>
                <x-button variant="secondary" type="submit">Save counts</x-button>
            </form>
            <h3 class="text-xs font-semibold uppercase text-muted">Named companies</h3>
            @foreach ($beneficiaries['named'] as $n)
                <p class="text-sm text-body">{{ $n['name'] }} @if (! $n['consent_public'])<span class="text-muted">(private)</span>@endif</p>
            @endforeach
            <form method="POST" action="{{ $r('named-beneficiaries') }}" class="flex flex-col gap-2">
                @csrf
                <input class="{{ $input }}" name="name" placeholder="Company name" required>
                <input class="{{ $input }}" name="region" placeholder="Region">
                <x-admin.checkbox-field name="consent_public" label="Company consented to be named publicly" />
                <x-button variant="secondary" type="submit">Add company</x-button>
            </form>
        </div>

        <form method="POST" action="{{ $r('updates') }}" enctype="multipart/form-data" class="{{ $card }}">
            @csrf
            <h2 class="text-sm font-semibold text-cream">Publish an update / report</h2>
            <input class="{{ $input }}" name="title" placeholder="Title" required>
            <textarea class="{{ $input }}" name="body" rows="4" placeholder="What happened" required></textarea>
            <input type="file" name="attachments[]" multiple class="text-xs text-body">
            <x-button variant="primary" type="submit">Publish</x-button>
            @foreach ($updates as $u)<p class="text-xs text-body">{{ $u->published_at?->toDateString() }} &middot; {{ $u->title }} ({{ $u->attachments->count() }} files)</p>@endforeach
        </form>

        <div class="{{ $card }}">
            <h2 class="text-sm font-semibold text-cream">Expenses</h2>
            @if ($can_finance)
                <form method="POST" action="{{ $r('expenses') }}" enctype="multipart/form-data" class="grid grid-cols-2 gap-2">
                    @csrf
                    <input class="{{ $input }}" type="number" min="1" name="amount_minor" placeholder="Amount (XAF)" required>
                    <select class="{{ $input }}" name="category">
                        @foreach (\Domain\Projects\Catalog::EXPENSE_CATEGORIES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select>
                    <input class="{{ $input }}" name="supplier" placeholder="Supplier">
                    <input class="{{ $input }}" type="date" name="spent_on" value="{{ now()->toDateString() }}" required>
                    <input class="{{ $input }} col-span-2" name="description" placeholder="Description" required>
                    <input type="file" name="receipt" class="col-span-2 text-xs text-body">
                    <x-button variant="primary" type="submit">Record expense</x-button>
                </form>
                <p class="text-xs text-muted">Above {{ \Shared\Money\Money::format((int) config('projects.expense_second_approval_minor')) }} a second finance admin must approve.</p>
            @endif
            @foreach ($expenses as $e)
                <div class="flex items-center justify-between text-sm text-body">
                    <span>{{ $e->spent_on?->toDateString() }} &middot; {{ $e->category }} &middot; {{ $money($e->amount_minor) }} &middot; {{ $e->status }}</span>
                    @if ($can_finance && $e->status === 'pending_approval' && $e->recorded_by !== auth()->id())
                        <form method="POST" action="{{ $r('expenses.approve', ['expense' => $e->id]) }}">@csrf<button class="text-xs text-gold">Approve</button></form>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="{{ $card }}">
            <h2 class="text-sm font-semibold text-cream">Contributions</h2>
            @if ($can_finance)
                <form method="POST" action="{{ $r('contributions') }}" class="grid grid-cols-2 gap-2">
                    @csrf
                    <input class="{{ $input }}" type="number" min="1" name="amount_minor" placeholder="Amount (XAF)" required>
                    <select class="{{ $input }}" name="source"><option value="manual">Manual</option><option value="grant">Grant</option></select>
                    <input class="{{ $input }}" name="display_name" placeholder="Display name (blank = anonymous)">
                    <x-button variant="secondary" type="submit">Record offline contribution</x-button>
                </form>
            @endif
            @foreach ($contributions as $c)
                <p class="text-xs text-body">#{{ $c->id }} &middot; {{ $c->is_anonymous ? 'Anonymous' : $c->display_name }} &middot; {{ $money($c->amount_minor) }} &middot; {{ $c->source }} &middot; {{ $c->status }}</p>
            @endforeach
        </div>

        <div class="{{ $card }}">
            <h2 class="text-sm font-semibold text-cream">History</h2>
            @foreach ($history as $h)
                <p class="text-xs text-body">{{ $h->created_at }} &middot; {{ $h->action }} &middot; user #{{ $h->actor_id ?? 'system' }}</p>
            @endforeach
        </div>
    </div>
</x-admin.shell>
