<x-layout :title="'Contribute — '.$project['title']">
    @vite('resources/css/fx/directory.css')
    <div class="fx-directory-theme">
    <section class="mx-auto flex max-w-xl flex-col gap-8 px-4 py-16 sm:px-6">
        <a href="{{ route('projects.show', $project['slug']) }}" class="text-xs font-semibold uppercase tracking-widest text-gold">&larr; {{ $project['title'] }}</a>
        <x-section-heading tag="h1" eyebrow="Contribute">Support this project</x-section-heading>
        <p class="text-sm text-body">
            {{ \Shared\Money\Money::format((int) ($project['funding']['remaining_minor']), $project['funding']['currency']) }} still needed.
            You will confirm the payment on your phone (MTN MoMo or Orange Money).
        </p>

        <form method="POST" action="{{ route('projects.contribute.store', $project['slug']) }}" class="flex flex-col gap-5">
            @csrf
            <label class="flex flex-col gap-1 text-sm text-body">Amount ({{ $project['funding']['currency'] }})
                <input name="amount_minor" type="number" min="{{ config('projects.min_contribution_minor') }}" step="1" value="{{ old('amount_minor') }}" required class="border border-border bg-surface px-3 py-2 text-cream">
            </label>
            @error('amount_minor')<p class="text-xs text-danger">{{ $message }}</p>@enderror

            <label class="flex flex-col gap-1 text-sm text-body">Mobile-money number
                <input name="msisdn" type="tel" value="{{ old('msisdn') }}" placeholder="+237 6XX XX XX XX" required class="border border-border bg-surface px-3 py-2 text-cream">
            </label>
            @error('msisdn')<p class="text-xs text-danger">{{ $message }}</p>@enderror

            <label class="flex flex-col gap-1 text-sm text-body">Operator
                <select name="channel" class="border border-border bg-surface px-3 py-2 text-cream">
                    <option value="">Detect from number</option>
                    <option value="mtn_momo">MTN Mobile Money</option>
                    <option value="orange_money">Orange Money</option>
                </select>
            </label>

            <label class="flex items-center gap-2 text-sm text-body">
                <input type="checkbox" name="anonymous" value="1" @checked(old('anonymous', true))> Contribute anonymously
            </label>
            <label class="flex flex-col gap-1 text-sm text-body">Public display name (if not anonymous)
                <input name="display_name" type="text" maxlength="80" value="{{ old('display_name') }}" class="border border-border bg-surface px-3 py-2 text-cream">
            </label>
            @error('display_name')<p class="text-xs text-danger">{{ $message }}</p>@enderror

            <x-button variant="primary" type="submit">Continue to payment</x-button>
        </form>
    </section>
    </div>
</x-layout>
