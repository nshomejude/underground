@php($fcfa = fn (int $n): string => number_format($n, 0, ',', "\u{202F}"))
<x-fx-pages.shell :title="__('pages.membership.apply_title', ['tier' => $tier->name])" :description="__('pages.membership.meta')">
    <x-fx-pages.hero
        :eyebrow="__('pages.membership.apply_eyebrow')"
        :title="__('pages.membership.apply_title', ['tier' => $tier->name])"
        :lead="$tier->audience.' '.__('pages.membership.apply_lead')"
        :crumbs="[__('pages.common.membership') => route('membership.index'), $tier->name => null]"
    />

    <section class="fx-pages-section fx-pages-heritage">
    <div class="fx-pages-container fx-pages-narrow fx-pages-form flex flex-col gap-6">
        <p class="fx-pages-panel" style="display:flex;gap:12px;align-items:center">
            <x-icon name="credit-card" class="h-5 w-5 shrink-0" />
            <span>{{ __('pages.membership.apply_fees', ['registration' => $fcfa($fees['registration']), 'annual' => $fcfa($fees['annual'])]) }}</span>
        </p>
        @if (session('reference'))
            <div class="flex flex-col gap-4 border border-gold/40 bg-surface px-6 py-8 sm:px-10 sm:py-10" role="status">
                <div class="flex items-center gap-3">
                    <x-icon name="check-circle" class="h-6 w-6 shrink-0 text-gold" />
                    <h2 class="font-serif text-2xl font-semibold text-cream">{{ __('pages.membership.received') }}</h2>
                </div>

                <p class="text-sm leading-relaxed text-body">
                    {{ __('pages.membership.received_text', ['tier' => $tier->name]) }}
                </p>

                <p class="inline-flex w-fit items-center gap-2 border border-border bg-ink px-4 py-2 font-mono text-sm tracking-wider text-gold-bright">
                    {{ session('reference') }}
                </p>

                <p class="text-xs leading-relaxed text-muted">
                    {{ __('pages.membership.received_track') }}
                    <a href="{{ route('membership.track', ['reference' => session('reference')]) }}" class="text-gold underline hover:text-gold-bright">
                        {{ route('membership.track') }}
                    </a>
                    &mdash; {{ __('pages.membership.no_account') }}
                </p>

                <x-button variant="secondary" href="{{ route('membership.index') }}" class="w-fit">
                    {{ __('pages.membership.back') }}
                </x-button>
            </div>
        @else
            <form class="fx-pages-panel flex flex-col gap-6" method="POST" action="{{ route('membership.store', ['tier' => $tier->slug->value]) }}" novalidate>
                @csrf

                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <label for="applicant_name" class="text-xs font-semibold uppercase tracking-widest text-body">
                            {{ __('pages.inquiries.f_name') }} <span class="text-gold" aria-hidden="true">*</span>
                            <span class="sr-only">required</span>
                        </label>
                        <input
                            type="text"
                            id="applicant_name"
                            name="applicant_name"
                            value="{{ old('applicant_name', auth()->user()?->name) }}"
                            required
                            aria-required="true"
                            @if ($errors->has('applicant_name')) aria-invalid="true" aria-describedby="applicant_name-error" @endif
                            class="border border-border bg-surface px-4 py-3 text-sm text-cream placeholder:text-muted focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                        >
                        @error('applicant_name')
                            <p id="applicant_name-error" class="text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-2">
                        <label for="organisation" class="text-xs font-semibold uppercase tracking-widest text-body">
                            {{ __('pages.inquiries.f_org') }}
                        </label>
                        <input
                            type="text"
                            id="organisation"
                            name="organisation"
                            value="{{ old('organisation') }}"
                            @if ($errors->has('organisation')) aria-invalid="true" aria-describedby="organisation-error" @endif
                            class="border border-border bg-surface px-4 py-3 text-sm text-cream placeholder:text-muted focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                        >
                        @error('organisation')
                            <p id="organisation-error" class="text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-2">
                        <label for="email" class="text-xs font-semibold uppercase tracking-widest text-body">
                            {{ __('pages.inquiries.f_email') }} <span class="text-gold" aria-hidden="true">*</span>
                            <span class="sr-only">required</span>
                        </label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="{{ old('email', auth()->user()?->email) }}"
                            required
                            aria-required="true"
                            @if ($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif
                            class="border border-border bg-surface px-4 py-3 text-sm text-cream placeholder:text-muted focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                        >
                        @error('email')
                            <p id="email-error" class="text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-2">
                        <label for="phone" class="text-xs font-semibold uppercase tracking-widest text-body">
                            {{ __('pages.inquiries.f_phone') }}
                        </label>
                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            value="{{ old('phone') }}"
                            @if ($errors->has('phone')) aria-invalid="true" aria-describedby="phone-error" @endif
                            class="border border-border bg-surface px-4 py-3 text-sm text-cream placeholder:text-muted focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                        >
                        @error('phone')
                            <p id="phone-error" class="text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-2 sm:col-span-2">
                        <label for="country" class="text-xs font-semibold uppercase tracking-widest text-body">
                            {{ __('pages.inquiries.f_country') }}
                        </label>
                        <input
                            type="text"
                            id="country"
                            name="country"
                            value="{{ old('country') }}"
                            @if ($errors->has('country')) aria-invalid="true" aria-describedby="country-error" @endif
                            class="border border-border bg-surface px-4 py-3 text-sm text-cream placeholder:text-muted focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                        >
                        @error('country')
                            <p id="country-error" class="text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex flex-col gap-2">
                    <div class="flex items-baseline justify-between">
                        <label for="statement" class="text-xs font-semibold uppercase tracking-widest text-body">
                            {{ __('pages.membership.f_statement') }} <span class="text-gold" aria-hidden="true">*</span>
                            <span class="sr-only">required, minimum 40 characters</span>
                        </label>
                        <span
                            data-char-counter-output="statement"
                            class="text-[11px] uppercase tracking-widest text-muted"
                            aria-live="polite"
                        >0 / 40 min</span>
                    </div>
                    <textarea
                        id="statement"
                        name="statement"
                        rows="6"
                        required
                        aria-required="true"
                        minlength="40"
                        data-char-counter
                        data-char-counter-min="40"
                        @if ($errors->has('statement')) aria-invalid="true" aria-describedby="statement-error" @endif
                        class="border border-border bg-surface px-4 py-3 text-sm text-cream placeholder:text-muted focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                        placeholder="{{ __('pages.membership.f_statement_ph') }}"
                    >{{ old('statement') }}</textarea>
                    @error('statement')
                        <p id="statement-error" class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <x-button variant="primary" type="submit">
                        {{ __('pages.membership.submit') }}
                        <x-icon name="lock" class="h-3.5 w-3.5" />
                    </x-button>
                </div>
            </form>
        @endif
    </div>
    </section>
</x-fx-pages.shell>
