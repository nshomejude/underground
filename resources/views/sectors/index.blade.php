<x-fx-pages.shell :title="__('pages.sectors.title')" :description="__('pages.sectors.lead')">
    <x-fx-pages.hero
        :eyebrow="__('pages.sectors.eyebrow')"
        :title="__('pages.sectors.title')"
        :lead="__('pages.sectors.lead')"
        :crumbs="[__('pages.sectors.title') => null]"
    />

    <section class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            @if ($sectors === [])
                <p class="fx-pages-prose">{{ __('pages.sectors.empty') }}</p>
            @else
                <div class="fx-pages-grid fx-pages-grid--3">
                    @foreach ($sectors as $i => $sector)
                        <x-fx-pages.card :icon="$sector->motif" :gold="$i % 2 === 1" :title="$sector->name" :text="$sector->summary"
                            :href="route('sectors.show', $sector->slug->value)" :link="__('pages.sectors.explore')" level="h2" />
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <x-fx-pages.cta :title="__('pages.capabilities.title')" :text="__('pages.capabilities.lead')">
        <a class="fx-pages-btn fx-pages-btn--cta" href="{{ route('capabilities.index') }}">{{ __('pages.capabilities.title') }} <x-icon name="arrow-right" /></a>
    </x-fx-pages.cta>
</x-fx-pages.shell>
