<x-layout :title="__('auth_pages.verify.title')">
    <section class="mx-auto flex max-w-md flex-col gap-10 px-4 py-16 sm:px-6 lg:py-24">
        <a href="{{ url('/') }}" class="mx-auto inline-flex" aria-label="{{ __('auth_pages.home') }}">
            <x-seal :size="112" />
        </a>
        <x-section-heading tag="h1" :eyebrow="__('auth_pages.eyebrow')">
            {{ __('auth_pages.verify.heading') }}
        </x-section-heading>

        <p class="text-sm leading-relaxed text-body">
            {{ __('auth_pages.verify.intro') }}
        </p>

        @if (session('status') === 'verification-link-sent')
            <p class="flex items-center gap-2 border border-success/40 bg-success/10 px-4 py-3 text-sm text-success" role="status">
                <x-icon name="check-circle" class="h-4 w-4 shrink-0" />
                {{ __('auth_pages.verify.sent') }}
            </p>
        @endif

        <form method="POST" action="{{ route('verification.send') }}">
            @csrf

            <x-button variant="primary" type="submit">
                {{ __('auth_pages.verify.resend') }}
                <x-icon name="rotate-cw" class="h-3.5 w-3.5" />
            </x-button>
        </form>
    </section>
</x-layout>
