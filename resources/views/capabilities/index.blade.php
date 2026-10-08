<x-fx-pages.shell :title="__('pages.capabilities.title')" :description="__('pages.capabilities.lead')">
    <x-fx-pages.hero
        :eyebrow="__('pages.capabilities.eyebrow')"
        :title="__('pages.capabilities.title')"
        :lead="__('pages.capabilities.lead')"
        :crumbs="[__('pages.capabilities.title') => null]"
    />

    <section class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            @if ($capabilities === [])
                <p class="fx-pages-prose">{{ __('pages.capabilities.empty') }}</p>
            @else
                <div class="fx-pages-grid fx-pages-grid--4">
                    @foreach ($capabilities as $i => $capability)
                        <x-fx-pages.card :icon="$capability->icon" :gold="$i % 2 === 1" :center="true" :title="$capability->title" :text="$capability->summary"
                            :href="route('capabilities.show', $capability->slug->value)" :link="__('pages.common.learn_more')" level="h2" />
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <x-fx-pages.cta :title="__('pages.sectors.title')" :text="__('pages.sectors.lead')">
        <a class="fx-pages-btn fx-pages-btn--cta" href="{{ route('sectors.index') }}">{{ __('pages.sectors.title') }} <x-icon name="arrow-right" /></a>
        <a class="fx-pages-btn fx-pages-btn--ghost" href="{{ route('contact') }}">{{ __('pages.common.contact_us') }}</a>
    </x-fx-pages.cta>
</x-fx-pages.shell>
