<x-layout :title="__('auth_pages.two_factor.title')">
    <section class="mx-auto flex max-w-md flex-col gap-10 px-4 py-16 sm:px-6 lg:py-24">
        <a href="{{ url('/') }}" class="mx-auto inline-flex" aria-label="{{ __('auth_pages.home') }}">
            <x-seal :size="112" />
        </a>

        <x-section-heading tag="h1" :eyebrow="__('auth_pages.eyebrow')">
            {{ __('auth_pages.two_factor.heading') }}
        </x-section-heading>

        <p class="text-sm text-body">{{ __('auth_pages.two_factor.intro') }}</p>

        <div aria-live="assertive">
            @if ($errors->any())
                <p class="border border-danger/40 bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">
                    {{ $errors->first() }}
                </p>
            @endif
        </div>

        <form method="POST" action="{{ route('two-factor.login') }}" novalidate class="flex flex-col gap-6">
            @csrf

            <div id="code-block" class="flex flex-col gap-2" @if (old('recovery_code') || $errors->has('recovery_code')) hidden @endif>
                <label for="code" class="text-xs font-semibold uppercase tracking-widest text-body">
                    {{ __('auth_pages.two_factor.code') }} <span class="text-gold" aria-hidden="true">*</span>
                    <span class="sr-only">{{ __('auth_pages.required') }}</span>
                </label>
                <input
                    type="text"
                    id="code"
                    name="code"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    pattern="[0-9 ]*"
                    maxlength="7"
                    autofocus
                    class="min-h-11 border border-border bg-surface px-4 py-3 text-center text-lg tracking-[0.3em] text-cream placeholder:text-muted focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                >
            </div>

            <div id="recovery-block" class="flex flex-col gap-2" @unless (old('recovery_code') || $errors->has('recovery_code')) hidden @endunless>
                <label for="recovery_code" class="text-xs font-semibold uppercase tracking-widest text-body">
                    {{ __('auth_pages.two_factor.recovery') }}
                </label>
                <input
                    type="text"
                    id="recovery_code"
                    name="recovery_code"
                    autocomplete="off"
                    autocapitalize="none"
                    spellcheck="false"
                    placeholder="xxxxx-xxxxx"
                    maxlength="30"
                    class="min-h-11 border border-border bg-surface px-4 py-3 text-sm text-cream placeholder:text-muted focus:border-gold focus:outline-none focus:ring-1 focus:ring-gold"
                >
            </div>

            <x-button variant="primary" type="submit">
                {{ __('auth_pages.two_factor.submit') }}
                <x-icon name="arrow-right" class="h-3.5 w-3.5" />
            </x-button>

            <button type="button" id="toggle-recovery" class="inline-flex min-h-11 items-center self-start text-sm text-gold underline decoration-gold/40 underline-offset-4 hover:text-gold-bright" aria-controls="recovery-block code-block">
                {{ __('auth_pages.two_factor.use_recovery') }}
            </button>
        </form>

        <noscript><style>#recovery-block { display: flex !important; } #toggle-recovery { display: none; }</style></noscript>

        <p class="text-sm text-body">
            <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center text-gold underline decoration-gold/40 underline-offset-4 hover:text-gold-bright">{{ __('auth_pages.two_factor.back') }}</a>
        </p>
    </section>

    <script>
        (function () {
            var btn = document.getElementById('toggle-recovery');
            var codeBlock = document.getElementById('code-block');
            var recBlock = document.getElementById('recovery-block');
            var code = document.getElementById('code');
            var rec = document.getElementById('recovery_code');
            function show(useRecovery) {
                recBlock.hidden = !useRecovery;
                codeBlock.hidden = useRecovery;
                btn.textContent = useRecovery ? @json(__('auth_pages.two_factor.use_app')) : @json(__('auth_pages.two_factor.use_recovery'));
                if (useRecovery) { code.value = ''; rec.focus(); } else { rec.value = ''; code.focus(); }
            }
            btn.addEventListener('click', function () { show(recBlock.hidden); });
            if (!recBlock.hidden) btn.textContent = @json(__('auth_pages.two_factor.use_app'));
        })();
    </script>
</x-layout>
