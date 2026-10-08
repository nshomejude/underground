<x-admin.shell :title="__('admin_content.media.title')" :eyebrow="__('admin_content.media.eyebrow')" max-width="max-w-5xl">
    <p class="mb-6 text-sm text-muted">{{ __('admin_content.media.intro') }}</p>
    @error('image') <p class="mb-4 text-sm text-danger" role="alert">{{ $message }}</p> @enderror
    @error('credit') <p class="mb-4 text-sm text-danger" role="alert">{{ $message }}</p> @enderror

    @php($credits = [])
    @foreach ($groups as $group => $slots)
        <section class="mb-8">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wider text-muted">{{ $group }}</h2>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                @foreach ($slots as $slot => $s)
                    @php($r = $s['replacement'])
                    @if ($r)
                        @php($credits[] = '| `'.$slot.'` | '.$s['label'].' | '.$r->credit.' | '.substr((string) $r->updated_at, 0, 10).' |')
                    @endif
                    <article class="flex flex-col gap-3 rounded-adm border border-hairline bg-surface p-4 shadow-adm-xs" data-testid="slot-{{ $slot }}">
                        <div class="flex items-start gap-3">
                            <img src="{{ $s['url'] }}" alt="" class="h-20 w-32 flex-none rounded object-cover" loading="lazy">
                            <div class="min-w-0 text-sm">
                                <p class="font-semibold text-cream">{{ $s['label'] }}</p>
                                <p class="text-xs text-muted"><code>{{ $slot }}</code></p>
                                @if ($r)
                                    <p class="mt-1 text-xs text-body">{{ __('admin_content.media.replaced') }} · {{ __('admin_content.media.credit') }}: <span class="text-cream">{{ $r->credit }}</span></p>
                                @else
                                    <p class="mt-1 text-xs font-semibold text-gold">{{ __('admin_content.media.interim') }} <span class="font-normal text-muted">({{ $s['fallback'] }})</span></p>
                                @endif
                            </div>
                        </div>
                        <form method="POST" action="{{ route('admin.media.store', $slot) }}" enctype="multipart/form-data" class="flex flex-col gap-2">
                            @csrf
                            <label class="text-[13px] font-medium text-body" for="img-{{ $slot }}">{{ __('admin_content.media.image') }} <span class="text-xs text-muted">(JPG/PNG/WebP, ≤ 8 MB)</span></label>
                            <input id="img-{{ $slot }}" type="file" name="image" accept="image/jpeg,image/png,image/webp" required class="text-xs text-body">
                            <label class="text-[13px] font-medium text-body" for="credit-{{ $slot }}">{{ __('admin_content.media.credit') }}</label>
                            <input id="credit-{{ $slot }}" type="text" name="credit" maxlength="300" required value="{{ $r->credit ?? '' }}" placeholder="© Photographer, licence" class="rounded-adm border border-hairline bg-surface px-3 py-2 text-sm text-cream">
                            <div class="flex items-center gap-3">
                                <x-button variant="primary" type="submit">{{ __('admin_content.media.upload') }}</x-button>
                            </div>
                        </form>
                        @if ($r)
                            <form method="POST" action="{{ route('admin.media.destroy', $slot) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs font-semibold uppercase tracking-wider text-muted hover:text-cream">{{ __('admin_content.media.reset') }}</button>
                            </form>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach


    <section class="rounded-adm border border-hairline bg-surface p-4">
        <h2 class="mb-2 text-sm font-semibold text-cream">{{ __('admin_content.media.credits_title') }}</h2>
        <p class="mb-2 text-xs text-muted">{{ __('admin_content.media.credits_help') }}</p>
        <textarea readonly rows="6" class="w-full rounded-adm border border-hairline bg-surface p-2 font-mono text-xs text-cream" data-testid="credits-export">| Slot | Usage | Credit / licence | Replaced on |
|---|---|---|---|
{{ implode("\n", $credits) }}</textarea>
    </section>
</x-admin.shell>
