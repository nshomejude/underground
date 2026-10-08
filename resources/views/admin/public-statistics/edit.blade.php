@php($catalog = \Domain\Content\PublicStatistics\StatisticCatalog::class)
<x-admin.shell :title="__('admin_content.stats.title')" :eyebrow="__('admin_content.stats.eyebrow')" max-width="max-w-4xl">
    <p class="mb-6 text-sm text-muted">{{ __('admin_content.stats.intro') }}</p>

    <form method="POST" action="{{ route('admin.public-statistics.update') }}" class="flex flex-col gap-4">
        @csrf
        @method('PUT')

        @foreach ($stats as $key => $stat)
            @php($live = $catalog::hasLiveSource($key))
            @php($mode = old("stats.$key.mode", $stat['mode']))
            <fieldset class="grid grid-cols-1 gap-3 rounded-adm border border-hairline bg-surface px-5 py-4 shadow-adm-xs sm:grid-cols-4" data-testid="stat-{{ $key }}">
                <legend class="px-1 text-sm font-semibold text-cream">{{ __('admin_content.stats.'.$key) }}</legend>
                <div class="flex flex-col gap-1.5">
                    <label for="stat-{{ $key }}-mode" class="text-[13px] font-medium text-body">{{ __('admin_content.stats.mode') }}</label>
                    <select id="stat-{{ $key }}-mode" name="stats[{{ $key }}][mode]" class="rounded-adm border border-hairline bg-surface px-3 py-2 text-sm text-cream">
                        @if ($live)
                            <option value="live" @selected($mode === 'live')>{{ __('admin_content.stats.live') }}</option>
                        @endif
                        <option value="manual" @selected($mode === 'manual')>{{ __('admin_content.stats.manual') }}</option>
                    </select>
                    @error("stats.$key.mode") <p class="text-xs text-danger">{{ $message }}</p> @enderror
                </div>
                <x-admin.field :name="'stats['.$key.'][value]'" :error-key="'stats.'.$key.'.value'" :label="__('admin_content.stats.value')" :value="$settings[$key]['value'] ?? null" :required="false" maxlength="20" />
                <x-admin.field :name="'stats['.$key.'][as_of]'" :error-key="'stats.'.$key.'.as_of'" type="date" :label="__('admin_content.stats.as_of')" :value="$settings[$key]['as_of'] ?? null" :required="false" />
                <div class="flex flex-col justify-end gap-1 text-xs text-muted">
                    <span>{{ __('admin_content.stats.shown') }} <strong class="text-cream">{{ $stat['value'] !== '' ? $stat['value'] : '—' }}</strong></span>
                    @if ($live)
                        <span>{{ __('admin_content.stats.live_now', ['n' => $stat['live'] ?? '—']) }}</span>
                    @else
                        <span>{{ __('admin_content.stats.no_live') }}</span>
                    @endif
                </div>
            </fieldset>
        @endforeach

        <div class="flex items-center gap-4 pt-2">
            <x-button variant="primary" type="submit">{{ __('admin_content.save') }}</x-button>
        </div>
    </form>
</x-admin.shell>
