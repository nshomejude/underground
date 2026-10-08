@php
    $statusTones = [
        'submitted' => 'info',
        'under_review' => 'warning',
        'approved' => 'success',
        'declined' => 'danger',
    ];
@endphp

<x-admin.shell title="Membership Applications" eyebrow="Staff Review" description="Review, approve, or decline pending applications.">
        @if (empty($applications))
            <div class="flex flex-col items-center gap-3 rounded-adm border border-dashed border-hairline px-6 py-16 text-center">
                <x-icon name="briefcase" class="h-6 w-6 text-muted" />
                <p class="text-sm text-muted">No membership applications have been submitted yet.</p>
            </div>
        @else
            <div class="flex flex-col gap-3">
                @foreach ($applications as $application)
                    <article class="flex flex-col gap-4 rounded-adm border border-hairline bg-surface px-5 py-5 shadow-adm-xs sm:px-6 sm:py-6">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="flex flex-col gap-1">
                                <span class="font-mono text-xs tracking-wider text-muted">{{ $application->reference->value }}</span>
                                <a href="{{ route('admin.applications.show', $application->reference->value) }}" class="text-base font-semibold text-cream hover:text-gold">{{ $application->name }}</a>
                                @if ($application->organisation)
                                    <span class="text-sm text-body">{{ $application->organisation }}</span>
                                @endif
                            </div>

                            <x-status-badge
                                :label="$application->status()->label()"
                                :tone="$statusTones[$application->status()->value] ?? 'neutral'"
                            />
                        </div>

                        <dl class="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                            <div class="flex justify-between gap-4 sm:justify-start">
                                <dt class="shrink-0 text-muted">Tier</dt>
                                <dd class="min-w-0 break-words text-right text-body sm:text-left">{{ $application->tier->value }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 sm:justify-start">
                                <dt class="shrink-0 text-muted">Email</dt>
                                <dd class="min-w-0 break-words text-right text-body sm:text-left">{{ $application->email->value }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 sm:justify-start">
                                <dt class="shrink-0 text-muted">Submitted</dt>
                                <dd class="min-w-0 break-words text-right text-body sm:text-left">{{ $application->submittedAt->format('j M Y') }}</dd>
                            </div>
                            @if ($application->memberId())
                                <div class="flex justify-between gap-4 sm:justify-start">
                                    <dt class="shrink-0 text-muted">Member ID</dt>
                                    <dd class="min-w-0 break-words text-right font-mono text-gold-bright sm:text-left">{{ $application->memberId() }}</dd>
                                </div>
                                @if (Route::has('admin.members.show') && $application->status()->value === 'approved')
                                    <a href="{{ route('admin.members.show', $application->reference->value) }}" class="font-semibold text-gold hover:text-gold-bright">{{ __('admin_member.index.open') }} &rarr;</a>
                                @endif
                            @endif
                        </dl>

                        @unless ($application->status()->isTerminal())
                            <div class="flex flex-wrap gap-3 border-t border-hairline pt-4">
                                <form method="POST" action="{{ route('admin.applications.approve', $application->reference->value) }}">
                                    @csrf
                                    <x-button type="submit" variant="primary" class="!px-4 !py-2 !text-[11px]">
                                        <x-icon name="check-circle" class="h-3.5 w-3.5" />
                                        Approve
                                    </x-button>
                                </form>

                                <form method="POST" action="{{ route('admin.applications.decline', $application->reference->value) }}">
                                    @csrf
                                    <x-button type="submit" variant="secondary" class="!px-4 !py-2 !text-[11px] !border-danger !text-danger hover:!bg-danger hover:!text-cream">
                                        <x-icon name="x" class="h-3.5 w-3.5" />
                                        Decline
                                    </x-button>
                                </form>
                            </div>
                        @endunless
                    </article>
                @endforeach
            </div>
        @endif
</x-admin.shell>
