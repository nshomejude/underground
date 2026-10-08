@php
    $statusTones = [
        'submitted' => 'info',
        'under_review' => 'warning',
        'approved' => 'success',
        'declined' => 'danger',
    ];
@endphp

<x-admin.shell title="Application {{ $application->reference->value }}" eyebrow="Staff Review" max-width="max-w-3xl">
    <x-slot:actions>
        <a href="{{ route('admin.applications.index') }}" class="text-xs font-semibold uppercase tracking-wider text-muted hover:text-cream">
            &larr; Back to Queue
        </a>
    </x-slot:actions>

    <div class="flex flex-col gap-6 rounded-adm border border-hairline bg-surface p-6 shadow-adm-xs sm:p-8">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-hairline pb-6">
            <div class="flex flex-col gap-1">
                <span class="font-mono text-xs tracking-wider text-muted">{{ $application->reference->value }}</span>
                <h2 class="text-xl font-semibold text-cream">{{ $application->name }}</h2>
                @if ($application->organisation)
                    <span class="text-sm text-body">{{ $application->organisation }}</span>
                @endif
            </div>
            <x-status-badge
                :label="$application->status()->label()"
                :tone="$statusTones[$application->status()->value] ?? 'neutral'"
            />
        </div>

        <dl class="grid grid-cols-1 gap-x-8 gap-y-4 text-sm sm:grid-cols-2">
            <div class="flex flex-col gap-1">
                <dt class="text-xs uppercase tracking-wide text-muted">Tier</dt>
                <dd class="text-body">{{ collect($tiers)->first(fn ($t) => $t->slug->value === $application->tier->value)?->name ?? $application->tier->value }}</dd>
            </div>
            <div class="flex flex-col gap-1">
                <dt class="text-xs uppercase tracking-wide text-muted">Email</dt>
                <dd class="text-body">{{ $application->email->value }}</dd>
            </div>
            <div class="flex flex-col gap-1">
                <dt class="text-xs uppercase tracking-wide text-muted">Phone</dt>
                <dd class="text-body">{{ $application->phone ?? '—' }}</dd>
            </div>
            <div class="flex flex-col gap-1">
                <dt class="text-xs uppercase tracking-wide text-muted">Country</dt>
                <dd class="text-body">{{ $application->country ?? '—' }}</dd>
            </div>
            <div class="flex flex-col gap-1">
                <dt class="text-xs uppercase tracking-wide text-muted">Submitted</dt>
                <dd class="text-body">{{ $application->submittedAt->format('j M Y, g:ia') }}</dd>
            </div>
            @if ($application->memberId())
                <div class="flex flex-col gap-1">
                    <dt class="text-xs uppercase tracking-wide text-muted">Member ID</dt>
                    <dd class="font-mono text-gold-bright">{{ $application->memberId() }}</dd>
                </div>
                @if (Route::has('admin.members.show') && $application->status()->value === 'approved')
                    <div class="flex flex-col gap-1">
                        <dt class="text-xs uppercase tracking-wide text-muted">{{ __('admin_member.members') }}</dt>
                        <dd><a href="{{ route('admin.members.show', $application->reference->value) }}" class="font-semibold text-gold hover:text-gold-bright">{{ __('admin_member.index.open') }} &rarr;</a></dd>
                    </div>
                @endif
            @endif
        </dl>

        <div class="flex flex-col gap-2 border-t border-hairline pt-6">
            <span class="text-xs uppercase tracking-wide text-muted">Statement</span>
            <p class="whitespace-pre-line text-sm leading-relaxed text-body">{{ $application->statement }}</p>
        </div>

        @php
            $tierOptions = collect($tiers)->mapWithKeys(fn ($t) => [$t->slug->value => $t->name.($t->selfApply ? '' : ' (admin-assigned)')])->all();
        @endphp

        @if ($application->status()->value !== 'declined')
            <form method="POST" action="{{ route('admin.applications.tier', $application->reference->value) }}" class="flex flex-wrap items-end gap-3 border-t border-hairline pt-6">
                @csrf
                <div class="flex min-w-[16rem] flex-col gap-1.5">
                    <label for="tier" class="text-[13px] font-medium text-body">Membership tier</label>
                    <select name="tier" id="tier" required class="rounded-adm border border-hairline bg-surface px-3 py-2 text-sm text-cream focus:border-gold focus:outline-none focus:ring-2 focus:ring-gold/25">
                        @foreach ($tierOptions as $slug => $label)
                            <option value="{{ $slug }}" @selected($application->tier->value === $slug)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <x-button type="submit" variant="secondary">Change tier</x-button>
            </form>
        @endif

        @unless ($application->status()->isTerminal())
            <div class="flex flex-wrap gap-3 border-t border-hairline pt-6">
                <form method="POST" action="{{ route('admin.applications.approve', $application->reference->value) }}">
                    @csrf
                    <x-button type="submit" variant="primary">
                        <x-icon name="check-circle" class="h-3.5 w-3.5" />
                        Approve
                    </x-button>
                </form>

                <form method="POST" action="{{ route('admin.applications.decline', $application->reference->value) }}">
                    @csrf
                    <x-button type="submit" variant="secondary" class="!border-danger !text-danger hover:!bg-danger hover:!text-cream">
                        <x-icon name="x" class="h-3.5 w-3.5" />
                        Decline
                    </x-button>
                </form>
            </div>
        @endunless
    </div>
</x-admin.shell>
