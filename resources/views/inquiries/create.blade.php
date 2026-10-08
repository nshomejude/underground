<x-fx-pages.shell :title="__('pages.inquiries.title')">
    <x-fx-pages.hero
        :eyebrow="__('pages.inquiries.eyebrow')"
        :title="__('pages.inquiries.title')"
        :lead="__('pages.inquiries.lead')"
        :crumbs="[__('pages.common.contact_us') => route('contact'), __('pages.inquiries.eyebrow') => null]"
    />

    <section class="fx-pages-section fx-pages-heritage">
    <div class="fx-pages-container fx-pages-narrow fx-pages-form flex flex-col gap-10">
        @if (session('reference'))
            <div class="flex flex-col gap-4 border border-gold/40 bg-surface px-6 py-8 sm:px-10 sm:py-10" role="status">
                <div class="flex items-center gap-3">
                    <x-icon name="check-circle" class="h-6 w-6 shrink-0 text-gold" />
                    <h2 class="font-serif text-2xl font-semibold text-cream">{{ __('pages.inquiries.received') }}</h2>
                </div>

                <p class="text-sm leading-relaxed text-body">
                    {{ __('pages.inquiries.received_text') }}
                </p>

                <p class="inline-flex w-fit items-center gap-2 border border-border bg-ink px-4 py-2 font-mono text-sm tracking-wider text-gold-bright">
                    {{ session('reference') }}
                </p>

                <p class="text-xs leading-relaxed text-muted">
                    {{ __('pages.inquiries.received_track') }}
                    <a href="{{ route('inquiries.track', ['reference' => session('reference')]) }}" class="text-gold underline hover:text-gold-bright">
                        {{ route('inquiries.track') }}
                    </a>
                    &mdash; {{ __('pages.membership.no_account') }}
                </p>
            </div>
        @else
            <form class="fx-pages-panel flex flex-col gap-6" method="POST" action="{{ route('inquiries.store') }}" novalidate>
                @csrf

                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <label for="name" class="text-xs font-semibold uppercase tracking-widest text-body">
                            {{ __('pages.inquiries.f_name') }} <span class="text-gold" aria-hidden="true">*</span>
                            <span class="sr-only">required</span>
                        </label>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            value="{{ old('name') }}"
                            required
                            aria-required="true"
                            @if ($errors->has('name')) aria-invalid="true" aria-describedby="name-error" @endif
                            class="border border-border bg-surface px-4 py-3 text-sm text-cream placeholder:text-muted focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                        >
                        @error('name')
                            <p id="name-error" class="text-xs text-danger">{{ $message }}</p>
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
                            value="{{ old('email') }}"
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

                    <div class="flex flex-col gap-2">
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

                    <div class="flex flex-col gap-2">
                        <label for="interest" class="text-xs font-semibold uppercase tracking-widest text-body">
                            {{ __('pages.inquiries.f_interest') }} <span class="text-gold" aria-hidden="true">*</span>
                            <span class="sr-only">required</span>
                        </label>
                        <select
                            id="interest"
                            name="interest"
                            required
                            aria-required="true"
                            @if ($errors->has('interest')) aria-invalid="true" aria-describedby="interest-error" @endif
                            class="border border-border bg-surface px-4 py-3 text-sm text-cream focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                        >
                            <option value="" disabled {{ old('interest') ? '' : 'selected' }}>Select an area&hellip;</option>
                            @foreach ($interestAreas as $area)
                                <option value="{{ $area['value'] }}" @selected(old('interest') === $area['value'])>
                                    {{ $area['label'] }}
                                </option>
                            @endforeach
                        </select>
                        @error('interest')
                            <p id="interest-error" class="text-xs text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex flex-col gap-2">
                    <div class="flex items-baseline justify-between">
                        <label for="brief" class="text-xs font-semibold uppercase tracking-widest text-body">
                            {{ __('pages.inquiries.f_brief') }} <span class="text-gold" aria-hidden="true">*</span>
                            <span class="sr-only">required, minimum 20 characters</span>
                        </label>
                        <span
                            data-char-counter-output="brief"
                            class="text-[11px] uppercase tracking-widest text-muted"
                            aria-live="polite"
                        >0 / 20 min</span>
                    </div>
                    <textarea
                        id="brief"
                        name="brief"
                        rows="6"
                        required
                        aria-required="true"
                        minlength="20"
                        data-char-counter
                        data-char-counter-min="20"
                        @if ($errors->has('brief')) aria-invalid="true" aria-describedby="brief-error" @endif
                        class="border border-border bg-surface px-4 py-3 text-sm text-cream placeholder:text-muted focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                        placeholder="{{ __('pages.inquiries.f_brief_ph') }}"
                    >{{ old('brief', is_string(request()->query('programme')) ? __('programmes.apply_brief', ['programme' => \Illuminate\Support\Str::limit(request()->query('programme'), 150)]) : '') }}</textarea>
                    @error('brief')
                        <p id="brief-error" class="text-xs text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <x-button variant="primary" type="submit">
                        {{ __('pages.inquiries.submit') }}
                        <x-icon name="lock" class="h-3.5 w-3.5" />
                    </x-button>
                </div>
            </form>
        @endif
    </div>
    </section>

    <section class="fx-pages-section fx-pages-section--white">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.inquiries.expect_eyebrow')" :title="__('pages.inquiries.expect_title')" />
            <div class="fx-pages-grid fx-pages-grid--3">
                @foreach (__('pages.inquiries.expect') as $i => $item)
                    <x-fx-pages.card :icon="$item['icon']" :gold="$i % 2 === 1" :title="$item['title']" :text="$item['text']" />
                @endforeach
            </div>
        </div>
    </section>
</x-fx-pages.shell>
