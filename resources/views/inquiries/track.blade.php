@php
    $statusTones = [
        'received' => 'info',
        'under_review' => 'warning',
        'engaged' => 'success',
        'declined' => 'danger',
        'archived' => 'neutral',
    ];
@endphp

<x-fx-pages.shell :title="__('pages.inquiries.track_title')">
    <x-fx-pages.hero
        :eyebrow="__('pages.inquiries.eyebrow')"
        :title="__('pages.inquiries.track_title')"
        :lead="__('pages.inquiries.track_lead')"
        :crumbs="[__('pages.common.contact_us') => route('contact'), __('pages.inquiries.track_title') => null]"
    />

    <section class="fx-pages-section fx-pages-heritage">
    <div class="fx-pages-container fx-pages-narrow fx-pages-form flex flex-col gap-10">
        <form method="GET" action="{{ route('inquiries.track') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="flex flex-1 flex-col gap-2">
                <label for="reference" class="text-xs font-semibold uppercase tracking-widest text-body">
                    Reference
                </label>
                <input
                    type="text"
                    id="reference"
                    name="reference"
                    value="{{ $reference }}"
                    placeholder="UG-2026-XXXXXX"
                    autocapitalize="characters"
                    autocomplete="off"
                    class="border border-border bg-surface px-4 py-3 font-mono text-sm text-cream placeholder:text-muted focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                >
            </div>

            <x-button variant="primary" type="submit" class="w-fit">
                Check Status
                <x-icon name="scan-line" class="h-3.5 w-3.5" />
            </x-button>
        </form>

        @if ($searched)
            @if ($inquiry)
                <div class="flex flex-col gap-6 border border-gold/40 bg-surface px-6 py-8 sm:px-10 sm:py-10" role="status">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <p class="inline-flex w-fit items-center gap-2 border border-border bg-ink px-4 py-2 font-mono text-sm tracking-wider text-gold-bright">
                            {{ $inquiry->reference->value }}
                        </p>

                        <x-status-badge
                            :label="$inquiry->status()->label()"
                            :tone="$statusTones[$inquiry->status()->value] ?? 'neutral'"
                        />
                    </div>

                    <dl class="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        <div class="flex flex-col gap-1">
                            <dt class="text-xs font-semibold uppercase tracking-widest text-muted">Interest Area</dt>
                            <dd class="text-body">{{ $inquiry->interest->label() }}</dd>
                        </div>
                        <div class="flex flex-col gap-1">
                            <dt class="text-xs font-semibold uppercase tracking-widest text-muted">Submitted</dt>
                            <dd class="text-body">{{ $inquiry->submittedAt->format('j M Y') }}</dd>
                        </div>
                    </dl>

                    <p class="text-xs leading-relaxed text-muted">
                        For privacy, only status is shown here. A partner will contact you directly at the
                        email address you provided with any updates.
                    </p>
                </div>
            @else
                <div class="flex items-center gap-3 border border-danger/40 bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">
                    <x-icon name="flag" class="h-5 w-5 shrink-0" />
                    We couldn&rsquo;t find an inquiry with that reference. Double-check it and try again.
                </div>
            @endif
        @endif
    </div>
    </section>
</x-fx-pages.shell>
